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
 * The hot refresh of a page in debug mode: a refresh that the phem controller sends after a
 * build of `phemc watch` (see phem_hot.js). The page renders again in full with its state, and the
 * answer has the document of the page when it changed (see HotDocument).
 *
 * @internal
 */
final class HotRefresh
{
    public function __construct(
        private readonly HotOpcache $opcache,
        private readonly HotDocuments $documents,
        private readonly HotDocument $document = new HotDocument(),
    ) {
    }

    /**
     * Before the render: the new code of the project, also before the end of the revalidation
     * time of OPcache.
     */
    public function prepare(): void
    {
        $this->opcache->refreshProject();
    }

    /**
     * The document of the page for the answer, when its hash is not the hash of the browser, with
     * the document of the browser when it is still in the cache.
     *
     * @param string|null $html  the HTML of the full render, with the token of the root element
     * @param string      $token the token of the root element
     * @param string|null $sent  the hash of the document in the browser
     *
     * @return array{document?: string, documentHash?: string, previousDocument?: string}
     */
    public function answer(?string $html, string $token, ?string $sent): array
    {
        $document = null !== $html ? $this->document->of($html, $token) : null;
        if (null === $document || $document['hash'] === $sent) {
            return [];
        }

        $this->documents->save($document['hash'], $document['html']);
        $answer = ['document' => $document['html'], 'documentHash' => $document['hash']];

        if (null !== $previous = $this->documents->find($sent)) {
            $answer['previousDocument'] = $previous;
        }

        return $answer;
    }
}
