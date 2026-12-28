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

namespace Phem\Metadata;

use Phem\Attribute\Cache;

/**
 * The #[Cache] attribute of the pages.
 */
final class CacheMetadata
{
    /**
     * @var array<string, ?Cache>
     */
    private array $caches = [];

    /**
     * @var array<string, array<class-string, list<string>>>
     */
    private array $entityCaches = [];

    public function __construct(private readonly ComponentMetadata $components = new ComponentMetadata())
    {
    }

    /**
     * The #[Cache] attribute of a page, or null (see Phem\Attribute\Cache).
     *
     * @throws \LogicException when #[Cache] is on a component, not on a page
     */
    public function cache(string $name): ?Cache
    {
        if (\array_key_exists($name, $this->caches)) {
            return $this->caches[$name];
        }

        $attribute = ReflectedName::of($name)?->getAttributes(Cache::class)[0] ?? null;
        if (null === $attribute) {
            return $this->caches[$name] = null;
        }

        if ($this->components->isComponent($name)) {
            throw new \LogicException(\sprintf('"%s" has #[Cache], but it is a component: a shared cache keeps the response of a page. Put #[Cache] on the pages that render it, and #[Broadcast(on: ...)] on the component to purge them.', $name));
        }

        return $this->caches[$name] = $attribute->newInstance();
    }

    /**
     * The entities of #[Cache(on: ...)] of a page, with the fields that purge it after an update
     * (see Phem\Attribute\Cache::entities()).
     *
     * @return array<class-string, list<string>>
     *
     * @throws \LogicException when a class of `on` does not exist, or #[Cache] is on a component
     */
    public function entityCaches(string $name): array
    {
        if (null === $this->cache($name)) {
            return [];
        }

        return $this->entityCaches[$name] ??= AttributeEntities::of($name, Cache::class);
    }
}
