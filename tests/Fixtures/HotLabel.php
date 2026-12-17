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

namespace Phem\Tests\Fixtures;

/**
 * The labels of the hot reload pages (tests/Fixtures/app/src/Ui/Hot): a test changes them, as a
 * change of the code would change what the components render.
 */
final class HotLabel
{
    public static string $badge = 'v1';
    public static string $footer = 'footer v1';

    public static function reset(): void
    {
        self::$badge = 'v1';
        self::$footer = 'footer v1';
    }
}
