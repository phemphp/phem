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
 * The last documents of the pages, by hash (see HotDocument), in the cache dir. The answer of a
 * hot refresh gives the document that the browser had with the new one: the phem controller then
 * knows which nodes of the page come from a script, and keeps them (see phem_hot.js).
 *
 * @internal
 */
final class HotDocuments
{
    /**
     * The documents that the dir keeps: the newest ones.
     */
    private const KEEP = 20;

    public function __construct(private readonly string $dir)
    {
    }

    public function save(string $hash, string $html): void
    {
        $file = $this->file($hash);
        if (null === $file) {
            return;
        }

        // A page that renders the same document again keeps it among the newest ones.
        if (is_file($file)) {
            @touch($file);

            return;
        }

        if (!is_dir($this->dir) && !@mkdir($this->dir, 0o777, true) && !is_dir($this->dir)) {
            return;
        }

        // A rename: a request never reads half a file.
        $tmp = $file.'.'.bin2hex(random_bytes(4));
        if (false !== @file_put_contents($tmp, $html)) {
            @rename($tmp, $file);
        }

        $this->prune();
    }

    public function find(?string $hash): ?string
    {
        $file = null !== $hash ? $this->file($hash) : null;
        $html = null !== $file && is_file($file) ? @file_get_contents($file) : false;

        return false !== $html ? $html : null;
    }

    private function file(string $hash): ?string
    {
        return 1 === preg_match('/\A[0-9a-f]{32}\z/', $hash) ? $this->dir.'/'.$hash.'.html' : null;
    }

    private function prune(): void
    {
        $files = glob($this->dir.'/*.html') ?: [];
        if (\count($files) <= self::KEEP) {
            return;
        }

        $times = array_map(static fn (string $file): int => (int) @filemtime($file), $files);
        array_multisort($times, \SORT_DESC, $files);

        foreach (\array_slice($files, self::KEEP) as $file) {
            @unlink($file);
        }
    }
}
