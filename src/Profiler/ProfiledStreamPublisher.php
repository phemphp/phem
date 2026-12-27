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

namespace Phem\Profiler;

use Phem\Stream\StreamPublisher;
use Phem\Stream\Topics;

/**
 * Keeps each published update in the Profile, for the profiler panel (debug mode only), with the
 * names of its topics (see Topics::name()).
 */
final class ProfiledStreamPublisher implements StreamPublisher
{
    public function __construct(
        private readonly StreamPublisher $inner,
        private readonly Profile $profile,
        private readonly Topics $topics = new Topics(),
    ) {
    }

    public function publish(array $groups): void
    {
        $this->inner->publish($groups);

        foreach (array_merge(...$groups) as $update) {
            $this->profile->published($update->topics, $update->data, $update->private, array_map($this->topics->name(...), $update->topics));
        }
    }
}
