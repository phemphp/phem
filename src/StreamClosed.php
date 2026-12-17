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

namespace Phem;

/**
 * The browser closed the stream of a `#[Streamed]` handler: the user clicked a `phem:cancel`
 * element, closed the tab or left the page. `$reply->stream->append()` and `replace()` throw it,
 * so the handler stops, and a `#[Transactional]` handler rolls back. Catch it in the handler to
 * keep a part of the work. Phem does not log it, and the browser gets no answer.
 */
final class StreamClosed extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The browser closed the stream of the event.');
    }
}
