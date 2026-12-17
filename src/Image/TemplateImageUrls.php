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

namespace Phem\Image;

/**
 * The URLs of a URL template (`phem.images.url`): `{src}`, `{width}` and `{quality}` get their
 * values. For example, `/cdn-cgi/image/width={width},quality={quality},format=auto{src}` for
 * Cloudflare, or `https://example.imgix.net{src}?w={width}&q={quality}&auto=format` for imgix.
 *
 * It resizes only the images of the application: a `src` that starts with one `/`. A URL of
 * another host gets no `srcset`.
 */
final class TemplateImageUrls implements ImageUrls
{
    public function __construct(
        private readonly string $template,
    ) {
        if (!str_contains($template, '{src}') || !str_contains($template, '{width}')) {
            throw new \InvalidArgumentException(\sprintf('The image URL template "%s" needs "{src}" and "{width}".', $template));
        }
    }

    public function url(string $src, int $width, int $quality): ?string
    {
        if (!str_starts_with($src, '/') || str_starts_with($src, '//')) {
            return null;
        }

        return strtr($this->template, ['{src}' => $src, '{width}' => (string) $width, '{quality}' => (string) $quality]);
    }
}
