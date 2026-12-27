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

namespace Phem\Http;

use Phem\Rendering\KeptRuns;
use Phem\Rendering\Tree;
use Phem\Rendering\UnchangedFibers;
use Phem\State\TreeShape;

/**
 * The Turbo Streams that morph the fibers that changed in the browser. Each stream replaces the
 * element with the fiber id (its root element or its `<phem-c>`).
 */
final class TurboStreams
{
    public function __construct(
        private readonly KeptRuns $runs = new KeptRuns(),
        private readonly UnchangedFibers $unchanged = new UnchangedFibers(),
    ) {
    }

    /**
     * @param Tree      $tree   a round of the event, after its last pass
     * @param TreeShape $before the shape of the page before the event: the browser reads the runs of
     *                          kept fibers from it, also for a round of listeners
     * @param bool      $fields whether the user can have changed a form field with the event (see
     *                          UnchangedFibers)
     */
    public function updates(Tree $tree, TreeShape $before, bool $fields = true): string
    {
        $streams = '';
        foreach ($tree->changedFibers() as $fiber) {
            $html = $this->runs->collapse($this->unchanged->html($fiber, $tree, $fields), $before);
            $streams .= \sprintf('<turbo-stream action="replace" method="morph" targets="[data-phem-c=%s]"><template>%s</template></turbo-stream>', $fiber->id, $html);
        }

        return $streams;
    }
}
