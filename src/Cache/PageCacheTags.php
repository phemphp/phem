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

namespace Phem\Cache;

use Phem\Attribute\Cache;
use Phem\Metadata\ComponentMetadata;
use Phem\Rendering\Fiber;
use Phem\Rendering\Tree;
use Phem\Stream\Topics;
use Symfony\Component\HttpFoundation\Request;

/**
 * The cache tags of the render of a page with #[Cache]: the topics of its URL, and of its
 * components with #[Broadcast] (see Topics::ofCachedPage()). The response gets them in a header
 * (see Phem\EventListener\CachedPageListener).
 */
final class PageCacheTags
{
    /**
     * The request attribute with the #[Cache] attribute of the page and its tags.
     */
    public const ATTRIBUTE = '_phem_cache';

    public function __construct(
        private readonly Topics $topics,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    /**
     * Puts the #[Cache] attribute of the page of the tree and its tags in the request, when the
     * page has #[Cache]. A render where the children of a `<Suspense>` threw gets no tags: the
     * shared cache must not keep its fallback or its error slot.
     */
    public function tag(Tree $tree, Request $request): void
    {
        $cache = $this->metadata->cache($tree->page);
        if (null === $cache || $tree->hasFailedSuspense()) {
            return;
        }

        $request->attributes->set(self::ATTRIBUTE, [$cache, $this->of($tree)]);
    }

    /**
     * The tags of the render of a page.
     *
     * @return list<string>
     */
    public function of(Tree $tree): array
    {
        $components = $this->topics->components(array_map(static fn (Fiber $fiber): string => $fiber->fqcn, $tree->rendered()));

        return $this->topics->ofCachedPage($tree->page, $tree->values, $components, $tree->props);
    }

    /**
     * The #[Cache] attribute of the page of a request and its tags, or null.
     *
     * @return array{0: Cache, 1: list<string>}|null
     */
    public static function fromRequest(Request $request): ?array
    {
        $value = $request->attributes->get(self::ATTRIBUTE);
        if (!\is_array($value) || !($value[0] ?? null) instanceof Cache || !\is_array($value[1] ?? null)) {
            return null;
        }

        return [$value[0], array_values(array_filter($value[1], \is_string(...)))];
    }
}
