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

// The sandbox app of the docs website: a single-file Symfony app. It runs in the browser with
// php-wasm. The browser writes the phemc output of an example into var/phem/, and sends each
// request of the iframe to this file.

use Phem\PhemBundle;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

require_once __DIR__.'/vendor/autoload_runtime.php';

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new TwigBundle(), new StimulusBundle(), new PhemBundle()];
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            // The sandbox has no secrets: the state of the examples is not private.
            'secret' => 'phem-sandbox',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'asset_mapper' => ['paths' => ['assets/']],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phem', ['build_dir' => '%kernel.project_dir%/var/phem']);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('routing.controllers');
    }
}

// `php index.php importmap:install` and the other commands run in the CLI.
return static function (array $context): Kernel|Application {
    $kernel = new Kernel($context['APP_ENV'] ?? 'dev', (bool) ($context['APP_DEBUG'] ?? true));

    return \PHP_SAPI === 'cli' ? new Application($kernel) : $kernel;
};
