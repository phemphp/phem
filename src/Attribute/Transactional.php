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
 * Runs event handlers in a database transaction (Doctrine ORM): on a class component, each event
 * handler of the component, and on a method, only this handler. When the handler returns, the
 * entity manager flushes and commits, and when it throws, the transaction rolls back. The handler
 * does not call `flush()`.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class Transactional
{
}
