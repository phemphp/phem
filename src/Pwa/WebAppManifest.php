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

namespace Phem\Pwa;

use Symfony\Component\AssetMapper\AssetMapperInterface;

/**
 * The web app manifest of the application (`phem.pwa`): the members that the browser reads to
 * install the application. An icon whose `src` is not a URL or an absolute path is a logical
 * path of AssetMapper (`images/icon-192.png`), so it gets its versioned URL.
 *
 * @phpstan-type Icon array{src: string, sizes: string, type: string|null, purpose: string|null}
 * @phpstan-type Options array{name: string, short_name: string|null, description: string|null, lang: string|null, start_url: string, scope: string, display: string, theme_color: string|null, background_color: string|null, icons: list<Icon>}
 */
final class WebAppManifest
{
    public const DISPLAYS = ['fullscreen', 'standalone', 'minimal-ui', 'browser'];

    private const TYPES = [
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'avif' => 'image/avif',
    ];

    /**
     * @param Options $options
     */
    public function __construct(
        private readonly array $options,
        private readonly ?AssetMapperInterface $assets = null,
    ) {
    }

    /**
     * The members of the manifest, with no null value.
     *
     * @return array<string, mixed>
     */
    public function members(): array
    {
        $members = [
            'name' => $this->options['name'],
            'short_name' => $this->options['short_name'],
            'description' => $this->options['description'],
            'lang' => $this->options['lang'],
            'start_url' => $this->options['start_url'],
            'scope' => $this->options['scope'],
            'display' => $this->options['display'],
            'theme_color' => $this->options['theme_color'],
            'background_color' => $this->options['background_color'],
            'icons' => $this->icons(),
        ];

        return array_filter($members, static fn (mixed $value): bool => null !== $value && [] !== $value);
    }

    public function themeColor(): ?string
    {
        return $this->options['theme_color'];
    }

    /**
     * The icons with their URLs and their media types.
     *
     * @return list<array{src: string, sizes: string, type?: string, purpose?: string}>
     */
    public function icons(): array
    {
        $icons = [];
        foreach ($this->options['icons'] as $icon) {
            $type = $icon['type'] ?? self::TYPES[strtolower(pathinfo(parse_url($icon['src'], \PHP_URL_PATH) ?: '', \PATHINFO_EXTENSION))] ?? null;

            $icons[] = array_filter([
                'src' => $this->url($icon['src']),
                'sizes' => $icon['sizes'],
                'type' => $type,
                'purpose' => $icon['purpose'],
            ], static fn (?string $value): bool => null !== $value);
        }

        return $icons;
    }

    private function url(string $src): string
    {
        if (str_starts_with($src, '/') || 1 === preg_match('#^[a-z][a-z0-9+.-]*:#i', $src)) {
            return $src;
        }

        return $this->assets?->getAsset($src)->publicPath ?? '/'.$src;
    }
}
