<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Rendering;

use Phem\Argument\HeardEventValueResolver;
use Phem\Async\AsyncHandlers;
use Phem\Async\SlowHandlerCheck;
use Phem\Async\ThenCall;
use Phem\Async\ThenCalls;
use Phem\Attribute\Streamed;
use Phem\BrowserHistory;
use Phem\Handler\HandlerAttributes;
use Phem\Handler\MarkupCall;
use Phem\Listener\HeardEvent;
use Phem\Listener\ListenerRound;
use Phem\Listener\ListenerRounds;
use Phem\Metadata\ComponentMetadata;
use Phem\Reply;
use Phem\Routing\PageUrlGenerator;
use Phem\State\BoundValues;
use Phem\State\JoinedState;
use Phem\State\StateAccessor;
use Phem\State\StateCopies;
use Phem\State\StateValidator;
use Phem\Stream\SenderRefreshes;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs an event on a tree: the first pass renders the paths to the handler (see PathScope), the
 * handler runs, and the second pass renders the dirty fibers (see UpdateScope). prepare() and
 * finish() split it before the handlers: the response of a #[Streamed] handler sends its headers
 * there (see Phem\Http\EventStream). Then the listeners of the events of the handlers run in
 * rounds, each one with its two passes (see Phem\Listener\ListenerRounds).
 */
final class EventRenderer
{
    private readonly AsyncRunner $asyncRunner;
    private readonly LoadJoiner $joiner;
    private readonly ReplyStreams $streams;

    public function __construct(
        private readonly Renderer $renderer,
        private readonly PageUrlGenerator $urls,
        private readonly BoundValues $bound = new BoundValues(),
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly InputsComparator $inputs = new InputsComparator(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly ?SkippedRenderCheck $check = null,
        private readonly StateValidator $validator = new StateValidator(),
        private readonly StateCopies $copies = new StateCopies(),
        private readonly BrowserHistory $history = new BrowserHistory(),
        private readonly ?LoggerInterface $logger = null,
        private readonly ?SenderRefreshes $refreshes = null,
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
        private readonly ?ListenerRounds $rounds = null,
        private readonly AsyncHandlers $async = new AsyncHandlers(),
        private readonly ThenCalls $calls = new ThenCalls(),
        ?AsyncRunner $asyncRunner = null,
        ?LoadJoiner $joiner = null,
        private readonly ?SlowHandlerCheck $slow = null,
    ) {
        $this->streams = new ReplyStreams($renderer);
        $this->joiner = $joiner ?? new LoadJoiner($renderer, $state, $inputs, $metadata);
        $this->asyncRunner = $asyncRunner ?? new AsyncRunner($renderer, $state, $metadata, $calls, $history);
    }

    /**
     * The first pass of the event: it renders the paths to the handlers, and finds them. Returns
     * the outcome when the event ends here (a handler that is not in the page any more).
     */
    public function prepare(EventInput $input): PreparedEvent|EventOutcome
    {
        // The refreshes of an event that ended before its second pass are not of this event.
        $this->refreshes?->reset();

        return $this->guard(fn (): PreparedEvent|EventOutcome => $this->firstPhase($input));
    }

    /**
     * The first pass of a call of Phem\Reply::then(): it renders the path to its component, on the
     * state that the page has now. The method runs then as a handler of the event. The outcome is
     * `dropped` when the page does not have the component any more.
     *
     * @param EventInput $input it has no handlers: the method is the handler
     */
    public function prepareCall(EventInput $input, ThenCall $call): PreparedEvent|EventOutcome
    {
        $this->refreshes?->reset();
        $tree = $input->tree;
        $id = PathScope::fiberOf($call->handler);
        if (!$tree->shape->has($id)) {
            return EventOutcome::dropped();
        }

        return $this->guard(function () use ($input, $tree, $call, $id): PreparedEvent|EventOutcome {
            $scoped = $this->firstPass($input, [$call->handler]);
            $component = $tree->fiberById($id)?->instance;
            if (null === $component) {
                return EventOutcome::dropped();
            }

            $closure = $this->calls->closure($component, $call);

            return null !== $closure ? $this->prepared($input, [$call->handler => $closure], $scoped) : EventOutcome::reload();
        });
    }

    /**
     * The event of a load that ended after other events changed the page (see LoadJoiner). The
     * outcome is `dropped` when the page does not have the boundaries any more.
     *
     * @param EventInput $input its stale fibers are the boundaries that render again
     */
    public function join(EventInput $input, JoinedState $joined): EventOutcome
    {
        $this->refreshes?->reset();
        $input->tree->markStale(...$input->stale);

        return $this->guard(fn (): EventOutcome => $this->joiner->join($input->tree, $joined, $input->dispatcher));
    }

    /**
     * The handlers and the second pass of the event: it renders the dirty fibers. Then the rounds
     * of listeners (see listen()). An #[Async] handler has no second pass (see AsyncRunner).
     *
     * @param StreamOutput|null $output where the chunks of a #[Streamed] handler go
     *
     * @throws \LogicException for a #[Streamed] handler with no output
     */
    public function finish(PreparedEvent $prepared, ?StreamOutput $output = null): EventOutcome
    {
        if ($prepared->streams() && null === $output) {
            throw new \LogicException('A #[Streamed] handler needs an output for its chunks.');
        }

        if (null !== $prepared->async) {
            return $this->guard(fn (): EventOutcome => $this->asyncRunner->run($prepared, $output));
        }

        $outcome = $this->guard(fn (): EventOutcome => $this->secondPhase($prepared, $output));

        return $this->checked($prepared, $this->listen($prepared, $outcome));
    }

    /**
     * The rounds of listeners after the handlers: each round runs the #[On] of the components for
     * the events of the round before, on the page after it, until a round dispatches no event that
     * a component of the page listens to (see Phem\Listener\ListenerRounds).
     */
    private function listen(PreparedEvent $prepared, EventOutcome $outcome): EventOutcome
    {
        if (null === $this->rounds) {
            return $outcome;
        }

        $tree = $prepared->input->tree;

        try {
            for ($n = 2; !$outcome->reload && null === $outcome->redirect && null !== $round = $this->rounds->next($tree, $n); ++$n) {
                $next = $this->guard(fn (): PreparedEvent => $this->roundPhase($round, $prepared));
                if ($next instanceof EventOutcome) {
                    return $next;
                }

                $tree = $round->tree;
                $outcome = $outcome->then($this->guard(fn (): EventOutcome => $this->secondPhase($next, null)));
            }
        } finally {
            // A reload, a redirect or an error ends the event: its other events go nowhere.
            $heard = $this->rounds->end();
        }

        return $outcome->withHeard($heard);
    }

    /**
     * The outcome with the warnings of the dev-mode checks. The check of the render runs after the
     * last round: a component that hears an event has its old HTML until its round.
     */
    private function checked(PreparedEvent $prepared, EventOutcome $outcome): EventOutcome
    {
        $warnings = $this->slow?->take() ?? [];

        // With the HTML of the page, all the components rendered.
        if (null === $this->check || $outcome->reload || null !== $outcome->redirect || null !== $outcome->html) {
            return $outcome->withWarnings($warnings);
        }

        $check = $this->check;
        $tree = $outcome->last();

        return $this->guard(fn (): EventOutcome => $outcome->withWarnings([...$warnings, ...$check->check($tree, $this->state->snapshot($tree))]));
    }

    /**
     * The first pass of a round of listeners: it renders the paths to the listening fibers, and
     * finds their calls. Each call gets its event (see HeardEventValueResolver).
     */
    private function roundPhase(ListenerRound $round, PreparedEvent $prepared): PreparedEvent
    {
        $tree = $round->tree;
        // The browser events of the rounds before stay, not the ones of this render.
        $keep = \count($prepared->input->dispatcher->dispatched());

        $scope = $this->firstScope($tree, $round->fibers);
        $this->renderer->render($tree, $scope);

        [$closures, $events] = $this->rounds?->calls($round) ?? [[], []];
        $requests = array_map(static fn (HeardEvent $heard): Request => HeardEventValueResolver::with($prepared->input->request, $heard->event), $events);

        return new PreparedEvent($prepared->input->onTree($tree), $closures, [], $this->states($tree), $this->copies->objects($tree), [], null !== $scope, keep: $keep, requests: $requests, headers: $prepared->headersSent(), late: true);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $phase
     *
     * @return T|EventOutcome
     */
    private function guard(\Closure $phase): mixed
    {
        try {
            return $phase();
        } catch (PageRedirect $e) {
            // The mount() of the page, or the function page, returned a RedirectTo.
            return EventOutcome::redirect($this->urls->redirect($e->redirect));
        } catch (\Throwable $e) {
            // The class of a component changed since the browser rendered the page (a deploy).
            $stale = StaleState::in($e);
            if (null === $stale) {
                throw $e;
            }

            // A bug in the state of a class gives the same reload at each event: the log tells why.
            $this->logger?->warning('Phem loads the page again: {message}', ['message' => $stale->getMessage(), 'exception' => $stale->getPrevious()]);

            return EventOutcome::reload($stale);
        }
    }

    private function firstPhase(EventInput $input): PreparedEvent|EventOutcome
    {
        $tree = $input->tree;
        $scoped = $this->firstPass($input, $input->handlers);

        $closures = [];
        foreach ($input->handlers as $handler) {
            // The element of the handler is disabled or inert now: the handler does not run.
            if ($tree->isOff($handler)) {
                continue;
            }

            $closure = $tree->handler($handler);
            if (null === $closure) {
                return EventOutcome::reload();
            }

            $closures[$handler] = $closure;
        }

        return $this->prepared($input, $closures, $scoped);
    }

    /**
     * The event after its first pass, with the closures of its handlers.
     *
     * @param array<string, \Closure> $closures
     */
    private function prepared(EventInput $input, array $closures, bool $scoped): PreparedEvent
    {
        $tree = $input->tree;
        $streamed = [];
        $async = null;
        foreach ($closures as $handler => $closure) {
            if ([] !== $this->attributes->of(MarkupCall::unwrap($closure)[0], Streamed::class)) {
                $streamed[] = $handler;
            }

            $async ??= $this->async->of($closure);
        }

        $before = $this->states($tree);
        $objects = $this->copies->objects($tree);

        // After the first pass, as the page in the browser was: the second pass shows the new
        // values as a change.
        $touched = $this->applyBound($tree, $input->bound);

        return new PreparedEvent($input, $closures, $streamed, $before, $objects, $touched, $scoped, async: $async);
    }

    private function secondPhase(PreparedEvent $prepared, ?StreamOutput $output): EventOutcome
    {
        $tree = $prepared->input->tree;
        $before = $prepared->before;

        // Only the handlers send browser events: not the render before them. A round of
        // listeners keeps the ones of the rounds before.
        $prepared->input->dispatcher->truncate($prepared->keep);

        $refresh = !$prepared->scoped || $prepared->input->full;
        $clearFiles = false;
        $e = null;
        $streamed = [];
        $calls = [];
        foreach ($prepared->closures as $handler => $closure) {
            // All the handlers get the same event. Each handler call has its own reply.
            $e ??= ($prepared->input->event)();
            $reply = new Reply($prepared->input->dispatcher, $this->history, $this->streams->of($tree, $handler, $closure, \in_array($handler, $prepared->streamed, true) ? $output : null, $prepared->headersSent()));
            $result = $this->renderer->dispatch($tree, $closure, $e, $reply, $prepared->requests[$handler] ?? $prepared->input->request);
            if ($result instanceof RedirectResponse) {
                return EventOutcome::redirect($result);
            }

            $refresh = $refresh || $reply->refreshes();
            $clearFiles = $clearFiles || $reply->clearsFiles();
            $calls = [...$calls, ...$this->calls->of($reply, $tree)];
            if (null !== $fiber = $reply->stream->changedFiber()) {
                $streamed[] = $fiber;
            }
        }

        $this->settle($tree, $before, $prepared->touched);
        // The second pass sees an object that changed in place as another object.
        $this->copies->renew($tree, $prepared->objects, $before);

        // The targets of the refreshes of the handlers render now with all the components in
        // them: the browser of the event gets them in the answer, and does not refresh again.
        $tree->markStale(...$this->refreshes?->takeStale($tree) ?? []);
        // The chunks changed the `phem:stream` elements of these components in the browser: their
        // HTML goes to it also when it did not change, so the page shows the server render again.
        $tree->markStale(...$streamed);

        if ($refresh) {
            $html = $this->renderer->render($tree);

            return EventOutcome::rendered($tree, $clearFiles, html: $html, calls: $calls);
        }

        $dirty = $this->dirty($tree, $before, $prepared->closures);
        $this->renderer->rerender($tree, Fiber::outermost($dirty), new UpdateScope(array_fill_keys(array_keys($dirty), true), $tree->shape, $this->inputs, $this->metadata, $prepared->late));

        return EventOutcome::rendered($tree, $clearFiles, calls: $calls);
    }

    /**
     * Sets the bound values, and touches them in the components with a Validation property.
     *
     * @param array<array-key, mixed> $bound
     *
     * @return array<string, true> the ids of the fibers with a bound value
     */
    private function applyBound(Tree $tree, array $bound): array
    {
        $touched = [];
        foreach ($this->bound->apply($tree, $bound) as $id => $fields) {
            $instance = $tree->fiberById($id)?->instance;
            if (null !== $instance) {
                $this->validator->touch($instance, $fields);
                $touched[$id] = true;
            }
        }

        return $touched;
    }

    /**
     * Validates the components with a Validation property whose state changed in the event, or
     * that got a bound value, after the handlers.
     *
     * @param array<string, array<string, mixed>> $before
     * @param array<string, true>                 $touched
     */
    private function settle(Tree $tree, array $before, array $touched): void
    {
        foreach ($tree->rendered() as $fiber) {
            $instance = $fiber->instance;
            if (null === $instance || null === $this->metadata->validationProperty($instance::class)) {
                continue;
            }

            if (isset($touched[$fiber->id]) || !isset($before[$fiber->id]) || $before[$fiber->id] !== $this->state->export($instance)) {
                $this->validator->settle($instance);
            }
        }
    }

    /**
     * Renders the paths to the handlers, to the components of the bound values and to the stale
     * fibers.
     *
     * @param list<string> $handlers
     *
     * @return bool false when the full page rendered
     */
    private function firstPass(EventInput $input, array $handlers): bool
    {
        $tree = $input->tree;
        $bound = $input->bound;

        $owners = [];
        foreach ($bound as $key => $value) {
            if (\is_string($key)) {
                $owners[] = PathScope::fiberOf($key);
            }
        }

        // An id that the shape does not know is not in the page any more.
        $stale = array_values(array_filter(array_unique($input->stale), $tree->shape->has(...)));
        $tree->markStale(...$stale);

        $targets = array_map(PathScope::fiberOf(...), $handlers);
        $scope = $this->firstScope($tree, array_values(array_unique([...$targets, ...$owners])), $stale);

        // Only the path to one handler: the pass can end when it finds it.
        if ($scope instanceof PathScope && 1 === \count($handlers) && [] === $owners && [] === $stale) {
            $this->renderer->find($handlers[0], $tree, $scope);

            return true;
        }

        $this->renderer->render($tree, $scope);

        // The field of a bound value can be in a child of its owner: then the subtrees render.
        if (null !== $scope && $this->missesField($tree, $bound)) {
            $scope = $this->firstScope($tree, array_values(array_unique($targets)), array_values(array_unique([...$owners, ...$stale])));
            $this->renderer->render($tree, $scope);
        }

        $this->staleAncestors($tree, $stale);

        return null !== $scope;
    }

    /**
     * The scope of a first pass, or null when all the fibers render.
     *
     * @param list<string> $targets  fiber ids
     * @param list<string> $subtrees fiber ids: the targets whose full subtrees render
     */
    private function firstScope(Tree $tree, array $targets, array $subtrees = []): ?RenderScope
    {
        $paths = PathScope::to($tree->shape, $targets, $subtrees);

        return null !== $paths ? BoundaryScope::of($tree, $paths, $this->metadata) : null;
    }

    /**
     * Whether the last pass did not render the field of a bound value.
     *
     * @param array<array-key, mixed> $bound
     */
    private function missesField(Tree $tree, array $bound): bool
    {
        foreach ($bound as $key => $value) {
            if (\is_string($key) && null === $tree->bound($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Marks as stale the closest ancestor that rendered of each stale fiber that did not render.
     *
     * @param list<string> $stale
     */
    private function staleAncestors(Tree $tree, array $stale): void
    {
        foreach ($stale as $id) {
            for ($current = $id; null !== $current && !self::rendered($tree, $current); $current = $tree->shape->parentOf($current)) {
            }

            if (null !== $current && $current !== $id) {
                $tree->markStale($current);
            }
        }
    }

    private static function rendered(Tree $tree, string $id): bool
    {
        return true === $tree->fiberById($id)?->renderedIn($tree->pass);
    }

    /**
     * The state of each fiber with a component instance in the last pass.
     *
     * @return array<string, array<string, mixed>>
     */
    private function states(Tree $tree): array
    {
        $states = [];
        foreach ($tree->rendered() as $fiber) {
            if (null !== $fiber->instance) {
                $states[$fiber->id] = $this->state->export($fiber->instance);
            }
        }

        return $states;
    }

    /**
     * The fibers that render again: the fibers whose state changed, the owner of each handler, and
     * the stale fibers.
     *
     * @param array<string, array<string, mixed>> $before
     * @param array<string, \Closure>             $closures handler id => handler
     *
     * @return array<string, Fiber>
     */
    private function dirty(Tree $tree, array $before, array $closures): array
    {
        $dirty = [];
        foreach ($tree->rendered() as $fiber) {
            if ($tree->isStale($fiber->id) || (null !== $fiber->instance && (!isset($before[$fiber->id]) || $before[$fiber->id] !== $this->state->export($fiber->instance)))) {
                $dirty[$fiber->id] = $fiber;
            }
        }

        foreach ($closures as $handler => $closure) {
            $object = new \ReflectionFunction($closure)->getClosureThis();
            $owner = (null !== $object ? $tree->fiberOf($object) : null) ?? $tree->fiberById(PathScope::fiberOf($handler));
            if (null !== $owner) {
                $dirty[$owner->id] = $owner;
            }
        }

        return $dirty;
    }
}
