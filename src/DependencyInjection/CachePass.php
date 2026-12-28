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

use Phem\Cache\CacheTagsFormat;
use Phem\Metadata\BroadcastMetadata;
use Phem\Metadata\CacheMetadata;
use Phem\Metadata\ComponentMetadata;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Checks #[Cache] on the pages and the components of the manifest, and gives
 * Phem\Cache\CacheTargets the pages with #[Cache] and the components with #[Broadcast(on: ...)].
 * With no page with #[Cache], or no purger, it removes the purge and its Doctrine listener.
 */
final class CachePass implements CompilerPassInterface
{
    private const SERVICES = ['phem.cache_targets', 'phem.cache_purge', 'phem.doctrine.cache_purge_listener', 'phem.listener.cache_purge_flush'];

    /**
     * @throws \LogicException when a #[Cache] is not valid, when the purger of the `phem.cache.purger` option does not exist, or when the Souin purger cannot read the tags header
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('phem.build_dir')) {
            return;
        }

        $metadata = new ComponentMetadata();
        $broadcasts = new BroadcastMetadata($metadata);
        $caches = new CacheMetadata($metadata);

        $cached = [];
        $components = [];
        foreach (ManifestNames::of($container) as $name) {
            if (self::hasCache($caches, $name)) {
                $cached[] = $name;
            }

            if ($metadata->isComponent($name) && EntityBroadcastPass::hasEntities($broadcasts, $name)) {
                $components[] = $name;
            }
        }

        // With no Doctrine, a page with #[Cache] gets its headers, and nothing purges it.
        if (!$container->hasDefinition('phem.cache_targets')) {
            return;
        }

        $purger = $container->hasParameter('phem.cache.purger') ? $container->getParameter('phem.cache.purger') : null;
        if ([] === $cached || null === $purger) {
            foreach (self::SERVICES as $id) {
                $container->removeDefinition($id);
            }

            return;
        }

        if (!$container->hasAlias('phem.cache.purger')) {
            throw new \LogicException(\sprintf('The page "%s" has #[Cache], and the purger of the phem.cache.purger option is the Souin purger, which needs Symfony HttpClient: run "composer require symfony/http-client", or set phem.cache.purger to null (no purge) or to the id of your Phem\Cache\CachePurger service.', $cached[0]));
        }

        $id = self::target($container, 'phem.cache.purger');
        if (!$container->hasDefinition($id)) {
            throw new \LogicException(\sprintf('The page "%s" has #[Cache], but the purger "%s" of the phem.cache.purger option is not a service: give the id of a Phem\Cache\CachePurger service, or null (no purge).', $cached[0], $id));
        }

        self::checkFormat($container, $id, $cached[0]);

        $container->getDefinition('phem.cache_targets')->replaceArgument('$names', [...$cached, ...$components]);
    }

    /**
     * The tags header and its separator match the format of the purger, when it has one.
     *
     * @throws \LogicException when the purger reads the tags in another header, or with another separator
     */
    private static function checkFormat(ContainerBuilder $container, string $id, string $page): void
    {
        $class = self::classOf($container, $id);
        if (!is_subclass_of($class, CacheTagsFormat::class)) {
            return;
        }

        $header = $container->hasParameter('phem.cache.tags_header') ? $container->getParameter('phem.cache.tags_header') : 'Surrogate-Key';
        $header = \is_string($header) ? $header : 'Surrogate-Key';
        if (0 !== strcasecmp($header, $class::tagsHeader())) {
            throw new \LogicException(\sprintf('The page "%s" has #[Cache], and the purger "%s" reads the cache tags of a response in the "%s" header, not in "%s": set phem.cache.tags_header to "%s".', $page, $class, $class::tagsHeader(), $header, $class::tagsHeader()));
        }

        $separator = $container->hasParameter('phem.cache.tags_separator') ? $container->getParameter('phem.cache.tags_separator') : ', ';
        if (!\in_array($separator, $class::tagsSeparators(), true)) {
            throw new \LogicException(\sprintf('The page "%s" has #[Cache], and the purger "%s" reads the cache tags with "%s" between them: set phem.cache.tags_separator to "%s".', $page, $class, implode('" or "', $class::tagsSeparators()), $class::tagsSeparators()[0]));
        }
    }

    /**
     * The id of the service that an alias names, after all the aliases.
     */
    private static function target(ContainerBuilder $container, string $id): string
    {
        while ($container->hasAlias($id)) {
            $id = (string) $container->getAlias($id);
        }

        return $id;
    }

    /**
     * The class of a service. This pass runs before ResolveClassPass and
     * ResolveChildDefinitionsPass: a service with no class has its id as class, and a child
     * definition has the class of its parent.
     */
    private static function classOf(ContainerBuilder $container, string $id): string
    {
        $definition = $container->getDefinition($id);
        $class = $container->getParameterBag()->resolveValue($definition->getClass());

        while (null === $class && $definition instanceof ChildDefinition && $container->hasDefinition($definition->getParent())) {
            $definition = $container->getDefinition($definition->getParent());
            $class = $container->getParameterBag()->resolveValue($definition->getClass());
        }

        return \is_string($class) ? $class : $id;
    }

    /**
     * Whether a page has #[Cache]. It reads `on` too: an invalid #[Cache] fails the build, not
     * each Doctrine flush.
     *
     * @throws \LogicException when a component has #[Cache], when the maximum age is not positive, or when `on` is not valid
     */
    private static function hasCache(CacheMetadata $caches, string $name): bool
    {
        if (null === $caches->cache($name)) {
            return false;
        }

        $caches->entityCaches($name);

        return true;
    }
}
