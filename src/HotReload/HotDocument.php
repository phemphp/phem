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

namespace Phem\HotReload;

/**
 * The HTML of a page outside its root element, for the hot reload: the document of the page (its
 * `<head>` and the layout around `<Root>`). The root element (its tag, attributes and content)
 * becomes an empty `<phem-root>`, and the tags that `{{ head() }}` printed go away: the phem
 * controller puts them from the `<Head>` templates (see phem_head.js), and the templates of the
 * document stay. So the first render, a streamed render and an event of the same
 * code give the same HTML, and its hash tells the browser whether the document changed.
 *
 * @internal
 */
final class HotDocument
{
    /**
     * The tag that takes the place of the root element.
     */
    public const PLACEHOLDER = 'phem-root';

    /**
     * @param string $html  the HTML of the page, with the token of the root element (see Phem\Rendering\Tree::rootToken())
     * @param string $token the token of the root element
     *
     * @return array{html: string, hash: string}|null null when the HTML has no root element
     */
    public function of(string $html, string $token): ?array
    {
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html>'.$html, \LIBXML_NOERROR, 'UTF-8');

        // The token is an attribute of the root element, in the place of its state attributes.
        $root = $document->querySelector('['.$token.']');
        if (null === $root) {
            return null;
        }

        $root->replaceWith($document->createElement(self::PLACEHOLDER));

        foreach ($document->querySelectorAll('[data-phem-head]:not(template)') as $tag) {
            $tag->remove();
        }

        $out = $document->saveHtml();

        return ['html' => $out, 'hash' => hash('xxh128', $out)];
    }
}
