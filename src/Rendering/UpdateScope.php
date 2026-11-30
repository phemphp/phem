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

use Phem\Metadata\ComponentMetadata;
use Phem\State\TreeShape;

/**
 * The second pass of an event: the dirty fibers render (the owner of the handler, and the fibers
 * whose state changed), and in their subtrees a child renders only when it can change.
 *
 * @internal
 */
final class UpdateScope implements RenderScope
{
    /**
     * @param array<string, true> $dirty the ids of the dirty fibers
     */
    public function __construct(
        private readonly array $dirty,
        private readonly TreeShape $before,
        private readonly InputsComparator $inputs,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    public function renders(Fiber $fiber, ?FiberInputs $previous): bool
    {
        $fiber->propagated = false;
        if (isset($this->dirty[$fiber->id])
            || $fiber->refreshed
            || !$this->before->has($fiber->id)
            || null === $previous
            || $this->metadata->mountsEachRender($fiber->fqcn)
            || (null !== $fiber->slots && self::rendersNow($fiber->owner, $fiber))
            || !$this->inputs->same($previous, $fiber->inputs())) {
            return true;
        }

        return $fiber->propagated = $this->propagates($fiber);
    }

    /**
     * Whether an ancestor of the fiber renders in this pass.
     */
    private static function rendersNow(?Fiber $ancestor, Fiber $fiber): bool
    {
        if (null === $ancestor) {
            return false;
        }

        $pass = $fiber->parent->pass ?? null;
        for ($p = $fiber->parent; null !== $p && $p->pass === $pass && !$p->kept; $p = $p->parent) {
            if ($p === $ancestor) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a provider above the fiber that renders in this pass changed its context.
     */
    private function propagates(Fiber $fiber): bool
    {
        if (!$this->before->leadsToConsumer($fiber->id)) {
            return false;
        }

        $pass = $fiber->parent->pass ?? null;
        for ($p = $fiber->parent; null !== $p && $p->pass === $pass && !$p->kept; $p = $p->parent) {
            if ($p->changesContext) {
                return true;
            }
        }

        return false;
    }
}
