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
 * Makes OPcache read the files that changed since it cached them. OPcache checks the time of a
 * file only every `opcache.revalidate_freq` seconds (2 by default), so the request just after a
 * build can run the old code. Each invalidation is not forced: OPcache drops a script only when its
 * file is newer.
 *
 * @internal
 */
final class HotOpcache
{
    /**
     * @param string $stamp the file of the last message of the watcher that refreshBuild() saw
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly string $buildDir,
        private readonly string $stamp,
    ) {
    }

    /**
     * The compiled code of the build (see Phem\Manifest\Manifest::load()), before the bundle
     * loads it, at the boot of the kernel in debug mode. Only after a new message of the watcher:
     * the watcher writes `hot.json` after each build. Returns whether the build changed since the
     * last call.
     */
    public function refreshBuild(): bool
    {
        $current = @file_get_contents($this->buildDir.'/hot.json');
        if (false === $current || $current === @file_get_contents($this->stamp)) {
            return false;
        }

        if (!is_dir(\dirname($this->stamp))) {
            @mkdir(\dirname($this->stamp), 0o777, true);
        }

        @file_put_contents($this->stamp, $current);

        if (!self::enabled()) {
            return true;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->buildDir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                @opcache_invalidate($file->getPathname(), false);
            }
        }

        return true;
    }

    /**
     * The cached scripts of the project (the Twig cache, the services of `src/`), before a hot
     * render: they load later in the request.
     */
    public function refreshProject(): void
    {
        $status = self::enabled() ? @opcache_get_status(true) : false;
        if (!\is_array($status) || !\is_array($status['scripts'] ?? null)) {
            return;
        }

        $prefix = rtrim($this->projectDir, '/').'/';

        foreach (array_keys($status['scripts']) as $script) {
            if (str_starts_with((string) $script, $prefix)) {
                @opcache_invalidate((string) $script, false);
            }
        }
    }

    private static function enabled(): bool
    {
        return \function_exists('opcache_get_status') && \is_array(@opcache_get_status(false));
    }
}
