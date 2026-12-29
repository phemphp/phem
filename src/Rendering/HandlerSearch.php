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

use Phem\Attribute\Async;
use Phem\Handler\HandlerAttributes;
use Phem\Handler\HandlerCall;
use Phem\Html;
use Phem\State\TreeShape;
use Twig\Markup;

/**
 * The search for the handler of an event in the first pass. The pass ends when it finds the
 * handler: the markup after it (the other rows of a list) does not render only to be thrown away.
 *
 * It ends after the component of the handler, when this component has child components: the second
 * pass compares what they get with what they got (see UpdateScope). And it does not end early in
 * three cases:
 *
 * - The handler can change a component above its own, with a closure prop or a context: then the
 *   second pass compares the children of that component too.
 * - A prop of the component has markup. It can have a component of the page, which the handler can
 *   hide: only the full HTML of its parent tells where it is (see Tree::missing()).
 * - The handler is #[Async]. It has no second pass, so this pass has the components of the page: a
 *   component after the handler can listen to an event of the handler (see AsyncRunner).
 *
 * @internal
 */
final class HandlerSearch
{
    /**
     * The component of the handler: the pass ends after its render.
     */
    private ?Fiber $last = null;

    public function __construct(
        private readonly string $handler,
        private readonly TreeShape $shape,
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    /**
     * A handler of the pass has its id.
     *
     * @throws FirstPassEnd when nothing after it can matter for the event
     */
    public function registered(string $id, \Closure $handler, Tree $tree): void
    {
        if ($id !== $this->handler) {
            return;
        }

        [$target] = HandlerCall::unwrap($handler);
        if ([] !== $this->attributes->of($target, Async::class)) {
            return;
        }

        $component = new \ReflectionFunction($target)->getClosureThis();
        $fiber = null !== $component ? $tree->fiberOf($component) : null;
        if (null === $fiber || [] !== $fiber->contexts || self::reachesPage($fiber->props)) {
            return;
        }

        if ([] === $this->shape->childrenOf($fiber->id)) {
            throw new FirstPassEnd();
        }

        $this->last = $fiber;
    }

    /**
     * A fiber of the pass rendered.
     *
     * @throws FirstPassEnd when it is the component of the handler
     */
    public function rendered(Fiber $fiber): void
    {
        if ($fiber === $this->last) {
            throw new FirstPassEnd();
        }
    }

    /**
     * Whether a prop has a closure or markup.
     *
     * @param array<array-key, mixed> $props
     */
    private static function reachesPage(array $props): bool
    {
        return array_any($props, static fn (mixed $value): bool => match (true) {
            \is_array($value) => self::reachesPage($value),
            \is_string($value) => str_contains($value, ' data-phem-'),
            default => $value instanceof \Closure || $value instanceof Html || $value instanceof Markup,
        });
    }
}
