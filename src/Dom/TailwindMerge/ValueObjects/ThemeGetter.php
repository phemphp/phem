<?php

/*
 * This file is a copy of tales-from-a-dev/tailwind-merge-php v0.5.1
 * (https://github.com/tales-from-a-dev/tailwind-merge-php). Phem changed the namespace.
 *
 * (c) Sandro Gehri <sandrogehri@gmail.com>
 * (c) Tales from a Dev <romain@talesfroma.dev>
 *
 * For the full copyright and license information, please view the LICENSE file in
 * src/Dom/TailwindMerge (MIT).
 */

declare(strict_types=1);

namespace Phem\Dom\TailwindMerge\ValueObjects;

/**
 * @internal
 */
final class ThemeGetter
{
    public function __construct(
        public readonly string $key,
    ) {
    }

    /**
     * @param array<string, list<mixed>> $theme
     *
     * @return list<mixed>
     */
    public function get(array $theme): array
    {
        return $theme[$this->key] ?? [];
    }
}
