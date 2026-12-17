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

namespace Phem\Twig;

use Phem\Image\ImageTags;
use Phem\Rendering\Renderer;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

/**
 * `phem_image()`: the tags of an `<Image>` (see Phem\Image). phemc compiles
 * `<Image src="images/hero.jpg" alt="…" priority className="hero" />` to.
 *
 *     {% set _phem_image_0 = phem_image({'src': 'images/hero.jpg', 'alt': '…', 'priority': true}) %}
 *     {{ _phem_image_0.preload }}<img {{ phem_attrs(_phem_image_0.attributes, {'class': 'hero'}) }}>
 *
 * The preload is the template of a `<Head>` with the `<link rel="preload">`, so the page puts
 * it in its `<head>`, its `Link` header and its early hints (see Phem\Rendering\HeadTags).
 */
final class ImageRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private readonly Renderer $renderer,
        private readonly ImageTags $tags = new ImageTags(),
    ) {
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array{attributes: array<string, string>, preload: Markup}
     */
    public function image(array $props): array
    {
        $tag = $this->tags->tag($props);
        $link = $tag->link();

        return [
            'attributes' => $tag->attributes,
            'preload' => new Markup('' !== $link ? $this->renderer->head($link) : '', 'UTF-8'),
        ];
    }
}
