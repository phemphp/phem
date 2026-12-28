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
 * Streams the output of an event handler to the browser that sent the event, while it runs:
 * `$reply->stream->append('answer', $token)` sends the token now, to the `phem:stream="answer"`
 * element of the component (see Phem\ReplyStream). The answer of the event comes at the end, and
 * the page morphs as for any other event. The other events of the page wait for it, or not with
 * #[Async] (see Phem\Attribute\Async).
 *
 * The response of a streamed event sends its headers before the handler runs: the handler cannot
 * set cookies or headers.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Streamed
{
}
