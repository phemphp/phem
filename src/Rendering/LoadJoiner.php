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
use Phem\Metadata\ComponentMetadata;
use Phem\State\JoinedState;
use Phem\State\StateAccessor;
use Phem\Suspense;

/**
 * Puts the `<Suspense>` boundaries of a load event in a page that other events changed during the
 * load. The browser has the HTML of the load. So the first pass renders the paths to the boundaries
 * on the state of the load, then the components on them get the state of now. The second pass
 * renders what this change means for the boundaries: a component with the same props does not
 * render again.
 */
final class LoadJoiner
{
    public function __construct(
        private readonly Renderer $renderer,
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly InputsComparator $inputs = new InputsComparator(),
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    /**
     * @param Tree                   $tree       the tree of the page, with the state of the load and the joined shape. Its stale fibers render again
     * @param BrowserEventDispatcher $dispatcher it gets only the browser events of the second pass
     */
    public function join(Tree $tree, JoinedState $joined, BrowserEventDispatcher $dispatcher): EventOutcome
    {
        $paths = PathScope::to($tree->shape, $joined->boundaries);
        $this->renderer->render($tree, null !== $paths ? BoundaryScope::of($tree, $paths, $this->metadata) : null);
        $dispatcher->truncate(0);

        foreach ($joined->boundaries as $id) {
            // The state of another component does not come back this way.
            if (Suspense::class !== $tree->fiberById($id)?->fqcn) {
                return EventOutcome::dropped();
            }
        }

        $tree->moveTo($joined->state->fibers);

        $dirty = [];
        foreach ($tree->rendered() as $fiber) {
            $changes = null !== $fiber->instance ? $joined->changesOf($fiber->id) : [];
            if ([] !== $changes) {
                $this->state->restore($fiber->instance, $changes);
            }

            if ([] !== $changes || $tree->isStale($fiber->id)) {
                $dirty[$fiber->id] = $fiber;
            }
        }

        $scope = new UpdateScope(array_fill_keys(array_keys($dirty), true), $tree->shape, $this->inputs, $this->metadata);
        $this->renderer->rerender($tree, Fiber::outermost($dirty), $scope);

        return EventOutcome::rendered($tree);
    }
}
