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

namespace Phem\Async;

use Phem\Event;
use Phem\Handler\HandlerMiddleware;
use Phem\Handler\HandlerName;
use Phem\Reply;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The dev-mode check of a slow handler: the other events of the page wait for a handler with no
 * #[Async]. It measures each handler, and keeps a warning for each one that takes too long (see
 * Phem\Rendering\EventRenderer).
 */
final class SlowHandlerCheck implements HandlerMiddleware, ResetInterface
{
    private const DOCS = 'https://phem.dev/events#keep-the-page-usable-during-a-slow-handler';

    /**
     * @var list<string>
     */
    private array $warnings = [];

    /**
     * @param int $threshold the milliseconds that a handler can take with no warning
     */
    public function __construct(
        private readonly int $threshold,
        private readonly AsyncHandlers $async = new AsyncHandlers(),
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        $start = hrtime(true);
        $result = $next();
        $time = (hrtime(true) - $start) / 1e6;

        // After a redirect, the page has no other event to answer.
        if ($time < $this->threshold || $result instanceof RedirectResponse || $this->async->has($handler)) {
            return $result;
        }

        $name = HandlerName::of(new \ReflectionFunction($handler));
        $fix = $this->async->accepts($handler)
            ? 'Add #[Async] to it, and change the state in a method that it starts with $reply->then()'
            : 'Move the slow work to an #[Async] method of a class component, and start it with $reply->then()';
        $warning = \sprintf('%s took %d ms, and the page answers no other event during that time. %s. See %s', $name, $time, $fix, self::DOCS);

        $this->logger?->warning('[phem] '.$warning, ['handler' => $name, 'time' => $time]);
        $this->warnings[] = $warning;

        return $result;
    }

    /**
     * The warnings of the handlers that ran since the last call.
     *
     * @return list<string>
     */
    public function take(): array
    {
        $warnings = $this->warnings;
        $this->warnings = [];

        return $warnings;
    }

    public function reset(): void
    {
        $this->warnings = [];
    }
}
