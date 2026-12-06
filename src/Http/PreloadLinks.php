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

namespace Phem\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The hints of a page: its `<link rel="preload">`, `<link rel="modulepreload">` and
 * `<link rel="preconnect">` tags of its `<Head>` tags (see Phem\Rendering\HeadTags), as the
 * values of a `Link` header. The response of the page gets them, and the next requests to its
 * route get the hints that its URLs share in a `103 Early Hints` (see EarlyHints and
 * Phem\EventListener\EarlyHintsListener).
 */
final class PreloadLinks
{
    /**
     * The request attribute with the hints of the page.
     */
    public const ATTRIBUTE = '_phem_preload';

    /**
     * The values of `rel` that the browsers read in an early hint.
     */
    private const RELS = ['preload', 'modulepreload', 'preconnect'];

    /**
     * The attributes of a `<link>` tag that go in the header, after its `rel`.
     */
    private const PARAMS = ['as', 'type', 'crossorigin', 'media', 'imagesrcset', 'imagesizes', 'fetchpriority', 'integrity', 'referrerpolicy'];

    /**
     * Puts the hints of the `<link>` tags of a page in the request.
     *
     * @param list<array<string, string>> $links the attributes of the `<link>` tags of the page
     */
    public static function keep(Request $request, array $links): void
    {
        $request->attributes->set(self::ATTRIBUTE, self::values($links));
    }

    /**
     * The hints of the page of a request (see values()).
     *
     * @return list<string>
     */
    public static function fromRequest(Request $request): array
    {
        $values = $request->attributes->get(self::ATTRIBUTE);

        return \is_array($values) ? array_values(array_filter($values, \is_string(...))) : [];
    }

    /**
     * The hints of the `<link>` tags: the value of each one in a `Link` header, once, in their
     * order.
     *
     * @param list<array<string, string>> $links the attributes of the `<link>` tags
     *
     * @return list<string>
     */
    public static function values(array $links): array
    {
        $values = [];
        foreach ($links as $attributes) {
            $value = self::value($attributes);
            if (null !== $value) {
                $values[$value] = true;
            }
        }

        return array_keys($values);
    }

    /**
     * The `Link` header of hints, or null when there are none.
     *
     * @param list<string> $values the values of the hints (see values())
     */
    public static function header(array $values): ?string
    {
        return [] === $values ? null : implode(', ', $values);
    }

    /**
     * The value of one link in the header, or null when the tag is not a hint.
     *
     * @param array<string, string> $attributes
     */
    private static function value(array $attributes): ?string
    {
        $href = trim($attributes['href'] ?? '');
        $rels = array_values(array_intersect(self::RELS, preg_split('/\s+/', strtolower($attributes['rel'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY) ?: []));

        // A `<` or a `>` would end the URL, and a control character would end the header.
        if ('' === $href || [] === $rels || 1 === preg_match('/[<>\x00-\x20\x7f]/', $href)) {
            return null;
        }

        $value = '<'.$href.'>; rel="'.implode(' ', $rels).'"';
        foreach (self::PARAMS as $name) {
            if (!isset($attributes[$name])) {
                continue;
            }

            $param = $attributes[$name];
            if (1 === preg_match('/[\x00-\x1f\x7f]/', $param)) {
                return null;
            }

            $value .= '' === $param ? '; '.$name : '; '.$name.'="'.addcslashes($param, '"\\').'"';
        }

        return $value;
    }
}
