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

namespace Phem\Twig;

use Twig\Runtime\LoopContext;
use Twig\Runtime\LoopIterator;

/**
 * Keeps the place of the `loop` of a Twig context. A slot can render after the loop of its caller:
 * an event renders a component alone, and a `<Suspense>` renders at the end of the page. In
 * Twig 3, `loop` is an array, and a copy of the context keeps it. In Twig 4, it is an object that
 * moves with the loop.
 *
 * @internal
 */
final class LoopSnapshot
{
    /**
     * The same context, with a `loop` that stays at its place now. The `loop` of the loops around
     * it (`loop.parent`) stays too.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function of(array $context): array
    {
        $loop = $context['loop'] ?? null;
        if (!$loop instanceof LoopContext) {
            return $context;
        }

        $iterator = new \ReflectionProperty(LoopContext::class, 'loop');
        $parent = new \ReflectionProperty(LoopContext::class, 'parent');

        // An iterator cannot look ahead later (`loop.last`): the loop moves it. The two objects keep
        // the next item.
        $live = $iterator->getValue($loop);
        \assert($live instanceof LoopIterator);
        $live->hasNext();

        $context['loop'] = $kept = clone $loop;
        $iterator->setValue($kept, clone $live);

        $outer = $parent->getValue($loop);
        $parent->setValue($kept, \is_array($outer) ? $this->of($outer) : $outer);

        return $context;
    }
}
