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

namespace Phem\Stream;

/**
 * The URLs of a page, or the instances of a component, that show a changed entity (see
 * EntityTargets).
 */
final class EntityTarget
{
    /**
     * @param string|null $key the key of the instances of a component (see BroadcastKeys), or null for a page
     */
    public function __construct(
        public readonly string $topic,
        public readonly ?string $key = null,
    ) {
    }
}
