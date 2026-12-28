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

namespace Phem\Tests\Runtime;

use Phem\PhemBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\ResolveNamedArgumentsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * The optional constructor parameters of the services of Phem. A service that does not get one of
 * them works with a default (no logger, an empty cache), so nothing else shows the mistake.
 */
final class ServiceWiringTest extends TestCase
{
    /**
     * All the options that give a service to another one. A new option of this kind goes here.
     */
    private const array CONFIG = [
        'cache' => ['purger' => 'phem.cache.souin_purger'],
        'class_merger' => ['tailwind' => ['enabled' => true, 'cache' => 'app.psr16_cache']],
        'early_hints' => true,
        'hot_reload' => true,
        'images' => ['url' => '/cdn/{width}{src}'],
        'mercure' => ['subscriber_key' => 'subscriber', 'publisher_key' => 'publisher', 'publish_url' => 'http://localhost/.well-known/mercure'],
        'pwa' => ['name' => 'Acme'],
        'state_cache' => true,
        'suspense_stream' => true,
        'upload_rate_limiter' => 'uploads',
    ];

    /**
     * The parameters that keep their default on purpose.
     */
    private const array DEFAULTS = [
        // The panel shows an event that the controller refused too, so it reads a body of any size.
        'phem.data_collector $body',
    ];

    public function testAllTheOptionalServicesAreWired(): void
    {
        $services = self::services();

        $missing = [];
        foreach ($services as $id => $definition) {
            foreach (self::optionalServices($definition, $services) as $parameter) {
                if (null === self::argument($definition, $parameter)) {
                    $missing[] = $id.' $'.$parameter->name;
                }
            }
        }

        self::assertSame(self::DEFAULTS, $missing, 'Give these services in config/ or in PhemBundle.');
    }

    /**
     * The services of Phem with all the options on, in debug mode, with Doctrine.
     *
     * @return array<string, Definition>
     */
    private static function services(): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', true);
        $container->setParameter('kernel.bundles', ['DoctrineBundle' => 'Doctrine\Bundle\DoctrineBundle\DoctrineBundle']);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = new PhemBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([self::CONFIG], $container);
        new ResolveNamedArgumentsPass()->process($container);

        return array_filter($container->getDefinitions(), static fn (string $id): bool => str_starts_with($id, 'phem.'), \ARRAY_FILTER_USE_KEY);
    }

    /**
     * The parameters with a default that take a service. A default object with no service of its
     * class is a helper (HandlerAttributes), and a \Closure is for the tests.
     *
     * @param array<string, Definition> $services
     *
     * @return list<\ReflectionParameter>
     */
    private static function optionalServices(Definition $definition, array $services): array
    {
        $class = $definition->getClass();
        self::assertNotNull($class);
        self::assertTrue(class_exists($class), $class);

        $parameters = [];
        foreach (new \ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            if (!$parameter->isDefaultValueAvailable() || !$type instanceof \ReflectionNamedType || $type->isBuiltin() || \Closure::class === $type->getName()) {
                continue;
            }

            if (null === $parameter->getDefaultValue() || self::hasServiceOf($type->getName(), $services)) {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }

    /**
     * @param array<string, Definition> $services
     */
    private static function hasServiceOf(string $type, array $services): bool
    {
        return array_any($services, static fn (Definition $service): bool => is_a((string) $service->getClass(), $type, true));
    }

    /**
     * ResolveNamedArgumentsPass gives the position, or the name when an argument before it is missing.
     */
    private static function argument(Definition $definition, \ReflectionParameter $parameter): mixed
    {
        $arguments = $definition->getArguments();

        return $arguments[$parameter->getPosition()] ?? $arguments[$parameter->name] ?? null;
    }
}
