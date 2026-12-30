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

use Phem\Attribute\Transactional;

/**
 * Runs the event handlers of a `#[Transactional]` component, and the `#[Transactional]` handler
 * methods, in a transaction of the TransactionRunner.
 */
final class TransactionalMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly ?TransactionRunner $transactions = null,
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        if (!$this->isTransactional($call)) {
            return $next();
        }

        $transactions = $this->transactions ?? throw new \LogicException('A #[Transactional] handler needs Doctrine ORM: install doctrine/orm and doctrine/doctrine-bundle.');

        return $transactions->run($next);
    }

    /**
     * The attribute is on the class of the component, or on the method of the handler.
     */
    private function isTransactional(HandlerCall $call): bool
    {
        if (null === $call->component) {
            return false;
        }

        if ([] !== new \ReflectionObject($call->component)->getAttributes(Transactional::class)) {
            return true;
        }

        return [] !== $call->attributes(Transactional::class);
    }
}
