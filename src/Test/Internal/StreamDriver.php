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

namespace Phem\Test\Internal;

/**
 * A Driver whose events can stream (see Phem\Attribute\Streamed): the browser can close the
 * stream, as a click on a `phem:cancel` element does.
 *
 * @internal
 */
interface StreamDriver
{
    /**
     * The browser closes the stream of the next #[Streamed] event after this number of chunks, or
     * never (null).
     */
    public function closeStreamAfter(?int $chunks): void;
}
