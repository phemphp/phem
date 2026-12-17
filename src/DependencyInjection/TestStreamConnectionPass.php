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

namespace Phem\DependencyInjection;

use Phem\Test\Internal\TestStreamConnection;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * In the tests (`framework.test: true`), the connection of a #[Streamed] event closes when the
 * test says so (see Phem\Test\ComponentTester::closeStreamAfter()): the browser of a test has no
 * connection to close. A web server that runs the test environment keeps its own connection (see
 * TestStreamConnection).
 */
final class TestStreamConnectionPass implements CompilerPassInterface
{
    /**
     * The service of the connection.
     */
    public const ID = 'phem.stream_connection';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('test.service_container') || !$container->hasDefinition(self::ID)) {
            return;
        }

        $container->setDefinition(self::ID, new Definition(TestStreamConnection::class))
            ->setPublic(true);
    }
}
