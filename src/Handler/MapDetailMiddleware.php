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

use Phem\Attribute\MapDetail;
use Phem\Detail\DetailMapper;
use Phem\Event;
use Phem\Reply;

/**
 * Maps the detail of the event for each #[MapDetail] parameter of a handler, before the handler
 * and its transaction (see Phem\Attribute\MapDetail). When an object is not valid, the
 * Phem\Detail\InvalidDetail exception stops the event with a 400: the handler does not run.
 */
final class MapDetailMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly DetailMapper $details = new DetailMapper(),
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        foreach ($this->attributes->ofParameters($handler, MapDetail::class) as $name => [$attribute, $type]) {
            $this->details->map($event, $name, $type, $attribute);
        }

        return $next();
    }
}
