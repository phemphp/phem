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

use Phem\Dom\Attributes;

/**
 * The hot reload of a page in debug mode: the `data-phem-hot-value` attribute of its root element
 * tells the phem controller where the stream of `phemc watch` is, and the hash of its document.
 * With no watcher, the page has no attribute.
 *
 * @internal
 */
final class HotPage
{
    public const ATTRIBUTE = 'data-phem-hot-value';

    public function __construct(
        private readonly HotReloadUrl $url,
        private readonly HotDocuments $documents,
        private readonly HotDocument $document = new HotDocument(),
    ) {
    }

    /**
     * The attribute with a leading space, or '' when no watcher runs.
     *
     * @param string $html  the HTML of the page, with the token of the root element
     * @param string $token the token of the root element (see Phem\Rendering\Tree::rootToken())
     */
    public function attribute(string $html, string $token): string
    {
        $stream = $this->url->current();
        if (null === $stream) {
            return '';
        }

        // The answer of the next hot refresh gives this document back (see HotRefresh).
        $document = $this->document->of($html, $token);
        if (null !== $document) {
            $this->documents->save($document['hash'], $document['html']);
        }

        $value = [...$stream, 'document' => $document['hash'] ?? null];

        return ' '.Attributes::attr(self::ATTRIBUTE, json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
    }
}
