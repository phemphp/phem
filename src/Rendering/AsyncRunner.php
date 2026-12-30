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

use Phem\Async\ThenCalls;
use Phem\Binding\ComponentName;
use Phem\BrowserHistory;
use Phem\Listener\HeardEvent;
use Phem\Listener\HeardEvents;
use Phem\Listener\ListenerIndex;
use Phem\Listener\ListenerMetadata;
use Phem\Metadata\ComponentMetadata;
use Phem\Reply;
use Phem\State\StateAccessor;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Runs the #[Async] handler of an event after the first pass (see EventRenderer::prepare()). There
 * is no second pass: the handler cannot change the state, and its result goes to the methods of
 * `$reply->then()`.
 */
final class AsyncRunner
{
    private readonly ReplyStreams $streams;

    public function __construct(
        private readonly Renderer $renderer,
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
        private readonly ThenCalls $calls = new ThenCalls(),
        private readonly BrowserHistory $history = new BrowserHistory(),
        private readonly ?HeardEvents $heard = null,
        private readonly ListenerMetadata $listeners = new ListenerMetadata(),
    ) {
        $this->streams = new ReplyStreams($renderer);
    }

    /**
     * @param StreamOutput|null $output where the chunks of a #[Streamed] handler go
     *
     * @throws \LogicException when the handler changes the page, or when a component of the page
     *                         listens to an event of the handler
     */
    public function run(PreparedEvent $prepared, ?StreamOutput $output = null): EventOutcome
    {
        $tree = $prepared->input->tree;
        $prepared->input->dispatcher->truncate($prepared->keep);

        $before = $this->snapshot($tree);
        $event = ($prepared->input->event)();
        $calls = [];

        try {
            foreach ($prepared->closures as $handler => $closure) {
                $stream = $this->streams->of($tree, $handler, $closure, \in_array($handler, $prepared->streamed, true) ? $output : null, $prepared->headersSent());
                $reply = new Reply($prepared->input->dispatcher, $this->history, $stream, async: true);
                $result = $this->renderer->dispatch($tree, $closure, $event, $reply, $prepared->requests[$handler] ?? $prepared->input->request);
                $this->checkUnchanged($tree, $before);
                if ($result instanceof RedirectResponse) {
                    return EventOutcome::redirect($result);
                }

                $calls = [...$calls, ...$this->calls->of($reply, $tree)];
            }
        } finally {
            $heard = $this->heard?->take() ?? [];
        }

        $this->checkNotHeard($tree, $heard);

        return EventOutcome::async($calls);
    }

    /**
     * The state of each component of the last pass, and the number of changes of its feeds.
     *
     * @return array<string, array<string, int|string>> fiber id => property => value
     */
    private function snapshot(Tree $tree): array
    {
        $values = [];
        foreach ($tree->rendered() as $fiber) {
            $component = $fiber->instance;
            if (null === $component) {
                continue;
            }

            // The JSON text: an object that changes in place is the same object.
            $values[$fiber->id] = array_map(static fn (mixed $value): string => json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), $this->state->export($component));
            foreach ($this->metadata->feedProperties($component::class) as $property) {
                $values[$fiber->id][$property->getName()] = \count($property->getValue($component)->operations());
            }
        }

        return $values;
    }

    /**
     * @param array<string, array<string, int|string>> $before
     */
    private function checkUnchanged(Tree $tree, array $before): void
    {
        foreach ($this->snapshot($tree) as $id => $values) {
            foreach ($values as $property => $value) {
                if (($before[$id][$property] ?? null) !== $value) {
                    throw new \LogicException(\sprintf('The #[Async] handler changed $%s of <%s>, but the page does not keep the change: another event can change the state while the handler runs. Give the value to a method with `$reply->then($this->show(...), $value)`, and change the property there.', $property, ComponentName::short($tree->fiberById($id)->fqcn ?? '')));
                }
            }
        }
    }

    /**
     * @param list<HeardEvent> $heard
     */
    private function checkNotHeard(Tree $tree, array $heard): void
    {
        if ([] === $heard) {
            return;
        }

        $index = ListenerIndex::of($tree, $this->listeners);
        foreach ($heard as $event) {
            if ([] !== $index->fibersFor($event)) {
                throw new \LogicException(\sprintf('The #[Async] handler dispatched %s, and a component of the page listens to it with #[On]. A listener changes the page, so it cannot run in an #[Async] handler: dispatch the event in the method of `$reply->then()`.', $event->describe()));
            }
        }
    }
}
