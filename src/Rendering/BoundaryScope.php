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
use Phem\SuspenseStatus;

/**
 * The scope of the first pass of an event: the paths to its handlers (see PathScope), and the
 * markup that their components give to the `<Suspense>` boundaries that loaded. The content of a
 * boundary is slow. It does not render in this pass, but the pass learns what it gets now: the
 * second pass renders it again only when it gets something else (see UpdateScope).
 */
final class BoundaryScope implements RenderScope
{
    /**
     * @param array<string, true> $around the fibers on the way to a boundary, and the ones in it that have children
     */
    private function __construct(
        private readonly PathScope $paths,
        private readonly array $around,
        private readonly ComponentMetadata $metadata,
    ) {
    }

    /**
     * The scope for a tree with the state of the last render: only the paths when no boundary of the
     * page loaded.
     */
    public static function of(Tree $tree, PathScope $paths, ComponentMetadata $metadata = new ComponentMetadata()): RenderScope
    {
        $shape = $tree->shape;
        $around = [];
        foreach (array_keys($shape->fibers) as $id) {
            if (SuspenseStatus::Loaded === SuspenseStatus::ofState($tree->restored($id))) {
                $around += array_fill_keys($shape->pathTo($id), true);
                $around += array_fill_keys(array_filter($shape->subtree($id), static fn (string $child): bool => [] !== $shape->childrenOf($child)), true);
            }
        }

        return [] !== $around ? new self($paths, $around, $metadata) : $paths;
    }

    public function renders(Fiber $fiber, ?FiberInputs $previous): bool
    {
        if ($this->paths->renders($fiber, $previous)) {
            return true;
        }

        // With slots, the fiber renders again whenever the component of its markup does. Not when
        // it reads new data in each render: the pass would read them for nothing.
        return isset($this->around[$fiber->id]) && null !== $fiber->slots && !$this->metadata->mountsEachRender($fiber->fqcn);
    }
}
