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

/**
 * The source of the service worker: assets/dist/phem_service_worker.js, after a line with the
 * options of `phem.pwa` (`const PHEM_PWA = {…}`). The version is a hash of the options and of
 * the file, so a change of one of them changes the bytes of the worker, and the browser
 * installs it again. The source stays in memory until the file changes (a long-running worker
 * of FrankenPHP serves many requests).
 *
 * @phpstan-type Options array{scope: string, offline_page: string|null, manifest_path: string, service_worker_path: string, cache: array{pages: bool, max_pages: int, assets: bool, assets_prefix: string, precache: list<string>}}
 */
final class ServiceWorkerScript
{
    private ?string $source = null;
    private int|false $modified = false;

    /**
     * @param Options $options
     */
    public function __construct(
        private readonly array $options,
        private readonly string $file = __DIR__.'/../../assets/dist/phem_service_worker.js',
    ) {
    }

    public function scope(): string
    {
        return $this->options['scope'];
    }

    public function source(): string
    {
        clearstatcache(true, $this->file);
        $modified = @filemtime($this->file);
        if (null !== $this->source && $modified === $this->modified) {
            return $this->source;
        }

        $this->modified = $modified;
        $script = file_get_contents($this->file);
        if (false === $script) {
            throw new \RuntimeException(\sprintf('The service worker "%s" cannot be read.', $this->file));
        }

        $cache = $this->options['cache'];
        $offline = $this->options['offline_page'];
        $options = [
            'scope' => $this->options['scope'],
            'offlinePage' => $offline,
            'precache' => array_values(array_unique([...(null !== $offline ? [$offline] : []), ...$cache['precache']])),
            'cachePages' => $cache['pages'],
            'maxPages' => $cache['max_pages'],
            'cacheAssets' => $cache['assets'],
            'assetsPrefix' => $cache['assets_prefix'],
            'exclude' => [$this->options['manifest_path'], $this->options['service_worker_path']],
        ];

        $json = json_encode($options, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        $version = substr(hash('xxh128', $json.$script), 0, 16);

        return $this->source = \sprintf("const PHEM_PWA = %s;\n%s", json_encode(['version' => $version, ...$options], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), $script);
    }
}
