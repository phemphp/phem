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
 * The tags of an `<Image>` (see ImageTags): the attributes of its `<img>`, and, with
 * `priority`, the attributes of its `<link rel="preload">`.
 */
final class ImageTag
{
    /**
     * @param array<string, string>      $attributes the attributes of the `<img>`, in their order
     * @param array<string, string>|null $preload    the attributes of the `<link>`, or null
     */
    public function __construct(
        public readonly array $attributes,
        public readonly ?array $preload = null,
    ) {
    }

    /**
     * The HTML of the `<link>`, or '' with no preload.
     */
    public function link(): string
    {
        if (null === $this->preload) {
            return '';
        }

        $html = '<link';
        foreach ($this->preload as $name => $value) {
            $html .= ' '.$name.'="'.htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5).'"';
        }

        return $html.'>';
    }
}
