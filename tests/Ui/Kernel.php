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

namespace Phem\Tests\Ui;

use Phem\Test\TestKernel;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The test app of the Phem\Ui components: phemc compiles src/Ui as the components of the root
 * package (phem/phem), and tests/Ui/app/src as the app.
 */
final class Kernel extends TestKernel
{
    protected function sourceDir(): string
    {
        return 'tests/Ui/app/src';
    }

    protected function buildDir(): string
    {
        return 'var/phem-ui';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        // The test output has no log of the requests.
        $container->services()->set('logger', NullLogger::class);
    }
}
