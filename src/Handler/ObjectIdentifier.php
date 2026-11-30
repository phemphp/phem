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

namespace Phem\Handler;

/**
 * Identifies an object that a handler captures (`fn () => $this->remove($scientist)`), for
 * example the identifier of a Doctrine entity (see HandlerFingerprint).
 */
interface ObjectIdentifier
{
    /**
     * @return array<string, mixed>|null the identifier values, or null for an unknown object
     */
    public function identify(object $value): ?array;
}
