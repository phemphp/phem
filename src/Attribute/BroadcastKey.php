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

namespace Phem\Attribute;

/**
 * A prop or a property that identifies an instance of a component with #[Broadcast] (see
 * Phem\Stream\BroadcastKeys). The refresh of the component goes only to the instances with the
 * same values of its key props:
 * `$this->streams->toComponent(LikeButton::class, ['post' => $post])->refresh()`. Mark all the
 * props that identify the data of the component, and no prop that only changes its look.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class BroadcastKey
{
}
