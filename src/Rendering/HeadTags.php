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

namespace Phem\Rendering;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;

/**
 * The tags of the `<Head>` tags of a page (see Phem\Head). A `<Head>` renders a
 * `<template data-phem-head="depth">` with its tags where it stands, and fill() puts the winning
 * tags of all the templates of the page in the place of `{{ head() }}`. The deepest tag wins, and
 * with the same depth the last tag in the page wins.
 *
 * The templates stay in the page: a morph, a stream and a push change them as they change the
 * rest of the page, and the phem controller puts the winning tags in `document.head` again (see
 * assets/dist/phem_head.js). So a component that goes away takes its tags with it.
 */
final class HeadTags
{
    /**
     * The elements that a `<Head>` can have.
     */
    private const TAGS = ['title', 'meta', 'link'];

    /**
     * The attributes of a `<meta>` tag that make its key, in this order.
     */
    private const META_KEYS = ['name', 'property', 'http-equiv'];

    private const TEMPLATE = '#<template data-phem-head="(\d+)">(.*?)</template>#s';

    private ?string $token = null;

    /**
     * The attributes of the `<link>` tags of the last fill().
     *
     * @var list<array<string, string>>
     */
    private array $links = [];

    /**
     * The placeholder of `{{ head() }}`: fill() replaces it with the tags.
     */
    public function token(): string
    {
        return $this->token ??= 'phem-head-'.bin2hex(random_bytes(16));
    }

    /**
     * The template of a `<Head>`, or '' when it has no tags.
     *
     * @param int    $depth the depth of the `<Head>` in the tree of the components
     * @param string $html  the HTML of the children of the `<Head>`
     *
     * @throws \LogicException when the HTML has another element than `<title>`, `<meta>` and `<link>`, or text
     */
    public static function template(int $depth, string $html): string
    {
        $tags = implode('', array_map(self::html(...), self::elements($html, check: true)));

        return '' === $tags ? '' : '<template data-phem-head="'.$depth.'">'.$tags.'</template>';
    }

    /**
     * Replaces the placeholder of `{{ head() }}` with the winning tags of the templates of the
     * HTML. Each tag gets `data-phem-head`: the phem controller changes only these tags.
     *
     * @param string|null $page the page of the HTML, when it renders a `<Root>`
     *
     * @throws \LogicException when the page has tags and its document did not print `{{ head() }}`
     */
    public function fill(string $html, ?string $page = null): string
    {
        $this->links = [];

        if (null === $this->token || !str_contains($html, $this->token)) {
            if (null !== $page && str_contains($html, '<template data-phem-head="')) {
                throw new \LogicException(\sprintf('The page "%s" has <Head> tags, but its document does not print them: add `{{ head() }}` in the <head> of the document.', $page));
            }

            return $html;
        }

        preg_match_all(self::TEMPLATE, $html, $templates, \PREG_SET_ORDER);

        $keyed = [];
        $depths = [];
        $others = [];

        foreach ($templates as [, $depth, $tags]) {
            // The check again: a template of the page can only have the tags of template().
            foreach (self::elements($tags, check: true) as $element) {
                $element->setAttribute('data-phem-head', '');
                $tag = self::html($element);
                $key = self::key($element);

                if (null === $key) {
                    // Two `<link>` tags are duplicates only when they are the same.
                    if (!isset($others[$tag]) && 'link' === $element->localName) {
                        $this->links[] = self::attributes($element);
                    }

                    $others[$tag] = true;

                    continue;
                }

                // The first tag of a key gives its place, and the deepest tag gives its HTML.
                if (!isset($depths[$key]) || (int) $depth >= $depths[$key]) {
                    $keyed[$key] = $tag;
                    $depths[$key] = (int) $depth;
                }
            }
        }

        return str_replace($this->token, implode('', [...array_values($keyed), ...array_keys($others)]), $html);
    }

    /**
     * The attributes of the `<link>` tags that the last fill() put in the page, in their order.
     * The early hints of the page come from them (see Phem\Http\PreloadLinks).
     *
     * @return list<array<string, string>>
     */
    public function links(): array
    {
        return $this->links;
    }

    /**
     * The elements of the HTML of a `<Head>`.
     *
     * @return list<Element>
     *
     * @throws \LogicException when the HTML has another element than `<title>`, `<meta>` and `<link>`, or text
     */
    private static function elements(string $html, bool $check): array
    {
        if ('' === trim($html)) {
            return [];
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head>'.$html.'</head><body></body></html>', \LIBXML_NOERROR, 'UTF-8');

        // The parser moves an element that a <head> cannot have, and the text, to the <body>.
        if ($check) {
            foreach ([...($document->head?->childNodes ?? []), ...($document->body?->childNodes ?? [])] as $node) {
                self::check($node);
            }
        }

        // A loop on the siblings: a loop on the `children` collection leaves a cycle for the
        // collector.
        $elements = [];
        for ($element = $document->head?->firstElementChild; null !== $element; $element = $element->nextElementSibling) {
            $elements[] = $element;
        }

        return $elements;
    }

    /**
     * The HTML of a tag, with each `<`, `>`, `&` and quote escaped. The serializer of HTML keeps
     * the `<` and the `>` of an attribute and of the text of a `<title>`, so a `</template>` in a
     * value would close the template, and fill() would read what comes after it as tags.
     */
    private static function html(Element $element): string
    {
        $attributes = '';
        foreach ($element->attributes as $attribute) {
            $attributes .= ' '.$attribute->name.'="'.htmlspecialchars($attribute->value, \ENT_QUOTES | \ENT_HTML5).'"';
        }

        if ('title' !== $element->localName) {
            return '<'.$element->localName.$attributes.'>';
        }

        return '<title'.$attributes.'>'.htmlspecialchars((string) $element->textContent, \ENT_NOQUOTES | \ENT_HTML5).'</title>';
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(Element $element): array
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }

        unset($attributes['data-phem-head']);

        return $attributes;
    }

    /**
     * @throws \LogicException for an element that a `<Head>` cannot have, or for text
     */
    private static function check(Node $node): void
    {
        if ($node instanceof Element) {
            if (!\in_array($node->localName, self::TAGS, true) || 'http://www.w3.org/1999/xhtml' !== $node->namespaceURI) {
                throw new \LogicException(\sprintf('A <Head> has the <%s> element, but it can have only <title>, <meta> and <link> tags.', $node->localName));
            }

            return;
        }

        if (\XML_TEXT_NODE === $node->nodeType && '' !== trim((string) $node->textContent)) {
            throw new \LogicException(\sprintf('A <Head> has the text "%s", but it can have only <title>, <meta> and <link> tags.', trim((string) $node->textContent)));
        }
    }

    /**
     * The key of the duplicates of a tag, or null for a tag that has no key (a `<link>`).
     */
    private static function key(Element $element): ?string
    {
        if ('title' === $element->localName) {
            return 'title';
        }

        if ('meta' !== $element->localName) {
            return null;
        }

        foreach (self::META_KEYS as $attribute) {
            $value = $element->getAttribute($attribute);
            if (null !== $value) {
                return 'meta:'.$attribute.':'.strtolower($value);
            }
        }

        // A <meta> with none of the keys has no duplicates.
        return $element->hasAttribute('charset') ? 'meta:charset' : null;
    }
}
