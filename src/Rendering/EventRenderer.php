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

use Phem\BrowserEventDispatcher;
use Phem\BrowserHistory;
use Phem\Event;
use Phem\Metadata\ComponentMetadata;
use Phem\Reply;
use Phem\Routing\PageUrlGenerator;
use Phem\State\BoundValues;
use Phem\State\StateAccessor;
use Phem\State\StateCopies;
use Phem\State\StateValidator;
use Phem\Stream\SenderRefreshes;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs an event on a tree: the first pass renders the paths to the handler (see PathScope), the
 * handler runs, and the second pass renders the dirty fibers (see UpdateScope).
 */
final class EventRenderer
{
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
    ) {
    }

    /**
     * @param list<string>            $handlers   the handler ids: none for an event with only bound values or a refresh
     * @param array<array-key, mixed> $bound      the bound values: "<fiber>.<property>" => value
     * @param BrowserEventDispatcher  $dispatcher it gets only the browser events of the handlers
     * @param \Closure(): Event       $event      makes the event that the handlers get
     * @param list<string>            $stale      the ids of the stale fibers (see Tree::markStale())
     * @param Request|null            $request    the request that the handlers get
     * @param bool                    $full       render the full page after the handlers, also the document around the root element (a hot refresh, see Phem\HotReload\HotRefresh)
     */
    public function run(Tree $tree, array $handlers, array $bound, BrowserEventDispatcher $dispatcher, \Closure $event, array $stale = [], ?Request $request = null, bool $full = false): EventOutcome
    {
        // The refreshes of an event that ended before its second pass are not of this event.
        $this->refreshes?->reset();

        try {
            return $this->runPasses($tree, $handlers, $bound, $dispatcher, $event, $stale, $request, $full);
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

    /**
     * @param list<string>            $handlers
     * @param array<array-key, mixed> $bound
     * @param \Closure(): Event       $event
     * @param list<string>            $stale
     */
    private function runPasses(Tree $tree, array $handlers, array $bound, BrowserEventDispatcher $dispatcher, \Closure $event, array $stale, ?Request $request, bool $full): EventOutcome
    {
        $scoped = $this->firstPass($tree, $handlers, $bound, $stale);

        $closures = [];
        foreach ($handlers as $handler) {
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

        $before = $this->states($tree);

        $objects = $this->copies->objects($tree);

        // After the first pass, as the page in the browser was: the second pass shows the new
        // values as a change.
        $touched = $this->applyBound($tree, $bound);

        // Only the handlers send browser events: not the render before them.
        $dispatcher->reset();

        $refresh = !$scoped || $full;
        $clearFiles = false;
        $e = null;
        foreach ($closures as $closure) {
            // All the handlers get the same event. Each handler call has its own reply.
            $e ??= $event();
            $reply = new Reply($dispatcher, $this->history);
            $result = $this->renderer->dispatch($tree, $closure, $e, $reply, $request);
            if ($result instanceof RedirectResponse) {
                return EventOutcome::redirect($result);
            }

            $refresh = $refresh || $reply->refreshes();
            $clearFiles = $clearFiles || $reply->clearsFiles();
        }

        $this->settle($tree, $before, $touched);
        // The second pass sees an object that changed in place as another object.
        $this->copies->renew($tree, $objects, $before);

        // The targets of the refreshes of the handlers render now with all the components in
        // them: the browser of the event gets them in the answer, and does not refresh again.
        $tree->markStale(...$this->refreshes?->takeStale($tree) ?? []);

        if ($refresh) {
            $html = $this->renderer->render($tree);

            return EventOutcome::rendered(clearFiles: $clearFiles, html: $html);
        }

        $dirty = $this->dirty($tree, $before, $closures);
        $this->renderer->rerender($tree, self::roots($dirty), new UpdateScope(array_fill_keys(array_keys($dirty), true), $tree->shape, $this->inputs, $this->metadata));

        return EventOutcome::rendered($this->check?->check($tree, $this->state->snapshot($tree)) ?? [], $clearFiles);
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
     * @param list<string>            $handlers
     * @param array<array-key, mixed> $bound
     * @param list<string>            $stale
     *
     * @return bool false when the full page rendered
     */
    private function firstPass(Tree $tree, array $handlers, array $bound, array $stale): bool
    {
        $owners = [];
        foreach ($bound as $key => $value) {
            if (\is_string($key)) {
                $owners[] = PathScope::fiberOf($key);
            }
        }

        // An id that the shape does not know is not in the page any more.
        $stale = array_values(array_filter(array_unique($stale), $tree->shape->has(...)));
        $tree->markStale(...$stale);
        $scope = PathScope::to($tree->shape, array_values(array_unique(array_map(PathScope::fiberOf(...), $handlers))), array_values(array_unique([...$owners, ...$stale])));
        $this->renderer->render($tree, $scope);
        $this->staleAncestors($tree, $stale);

        return null !== $scope;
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
        $fiber = $tree->fiberById($id);

        return null !== $fiber && $fiber->pass === $tree->pass && !$fiber->kept;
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

    /**
     * The dirty fibers with no dirty ancestor: each one renders with its subtree.
     *
     * @param array<string, Fiber> $dirty
     *
     * @return list<Fiber>
     */
    private static function roots(array $dirty): array
    {
        $roots = [];
        foreach ($dirty as $fiber) {
            for ($p = $fiber->parent; null !== $p; $p = $p->parent) {
                if (isset($dirty[$p->id])) {
                    continue 2;
                }
            }

            $roots[] = $fiber;
        }

        return $roots;
    }
}
