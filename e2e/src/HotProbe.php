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

namespace App;

/**
 * The values of the hot reload page (src/Ui/Hot/HotPage.phem), from the files of var/:
 * HotReloadTest changes them, as a change of the code would change what the page renders.
 */
final class HotProbe
{
    public const LABEL = 'label';
    public const COLOR = 'color';
    public const SCRIPT = 'script';

    private const DEFAULTS = [self::LABEL => 'v1', self::COLOR => 'rgb(255, 0, 0)', self::SCRIPT => '1'];

    public static function file(string $key = self::LABEL): string
    {
        return \dirname(__DIR__).'/var/hot-probe-'.$key.'.txt';
    }

    public static function set(string $key, string $value): void
    {
        file_put_contents(self::file($key), $value);
    }

    public static function reset(): void
    {
        foreach (array_keys(self::DEFAULTS) as $key) {
            @unlink(self::file($key));
        }
    }

    public static function value(string $key = self::LABEL): string
    {
        $value = is_file(self::file($key)) ? file_get_contents(self::file($key)) : false;

        return false !== $value ? $value : self::DEFAULTS[$key];
    }

    public static function label(): string
    {
        return self::value(self::LABEL);
    }

    /**
     * The stylesheet of the document: the color of its footer.
     */
    public static function stylesheet(): string
    {
        return 'data:text/css,'.rawurlencode('#footer { color: '.self::value(self::COLOR).' }');
    }

    /**
     * A module of the document: a change of it loads the page again.
     */
    public static function script(): string
    {
        return 'data:text/javascript,'.rawurlencode('window.hotScript = '.json_encode(self::value(self::SCRIPT)));
    }
}
