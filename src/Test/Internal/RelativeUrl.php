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

namespace Phem\Test\Internal;

/**
 * Resolves a URL as a link or a form of a page does.
 *
 * @internal
 */
final class RelativeUrl
{
    /**
     * A URL as a link of a page opens it: an absolute URL as it is, and a relative URL on the
     * scheme, the host and the path of the page.
     *
     * @param string $from the URL of the page, or "" for no page
     */
    public static function resolve(string $from, string $uri): string
    {
        if ('' === $from || 1 === preg_match('#^[a-z][a-z0-9+.-]*:#i', $uri)) {
            return $uri;
        }

        $base = parse_url($from);
        $base = false !== $base ? $base : [];
        $origin = self::origin($from);
        $path = $base['path'] ?? '/';
        $query = isset($base['query']) ? '?'.$base['query'] : '';

        return match (true) {
            str_starts_with($uri, '//') => (isset($base['scheme']) ? $base['scheme'].':' : '').$uri,
            str_starts_with($uri, '/') => $origin.self::withoutDots($uri),
            '' === $uri, str_starts_with($uri, '#') => $origin.$path.$query,
            str_starts_with($uri, '?') => $origin.$path.$uri,
            default => $origin.self::withoutDots(substr($path, 0, (int) strrpos($path, '/') + 1).$uri),
        };
    }

    /**
     * The origin of a URL (`https://example.com:8443`), or "" for a URL with no scheme or host.
     */
    public static function origin(string $url): string
    {
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * The URL path with no `.` and `..` segments, as the browser resolves it (`/a/b/../c` →
     * `/a/c`). The query and the fragment stay as they are.
     */
    private static function withoutDots(string $uri): string
    {
        $end = strcspn($uri, '?#');
        $path = substr($uri, 0, $end);

        $segments = [];
        $parts = explode('/', $path);
        foreach ($parts as $i => $segment) {
            if ('..' === $segment) {
                if (\count($segments) > 1) {
                    array_pop($segments);
                }
            } elseif ('.' !== $segment) {
                $segments[] = $segment;
            }

            // A path that ends with `.` or `..` keeps its trailing slash.
            if (('.' === $segment || '..' === $segment) && $i === \count($parts) - 1) {
                $segments[] = '';
            }
        }

        return implode('/', $segments).substr($uri, $end);
    }
}
