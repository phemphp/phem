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

use Phem\Test\Internal\ServerErrors;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * In the tests (`framework.test: true`), a listener keeps the exception of a server error, so
 * that `visit()` throws it in the test.
 */
final class TestServerErrorsPass implements CompilerPassInterface
{
    /**
     * The service of the ServerErrors listener.
     */
    public const ID = 'phem.test.server_errors';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('test.service_container')) {
            return;
        }

        $container->setDefinition(self::ID, new Definition(ServerErrors::class))
            ->setPublic(true)
            ->addTag('kernel.event_listener', ['event' => KernelEvents::EXCEPTION, 'priority' => 2048])
            ->addTag('kernel.reset', ['method' => 'reset']);
    }
}
