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
 * Sends updates to the subscribers of their topics (the Mercure hub of FrankenPHP, see
 * FrankenPhpPublisher).
 */
interface StreamPublisher
{
    /**
     * The updates of a group can go at the same time, in any order. A group goes after the groups
     * before it.
     *
     * An error does not fail the work that published: an implementation logs it.
     *
     * @param list<list<StreamUpdate>> $groups
     */
    public function publish(array $groups): void;
}
