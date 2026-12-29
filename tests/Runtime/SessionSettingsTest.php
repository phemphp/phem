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

namespace Phem\Tests\Runtime;

use Phem\Http\SessionSettings;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The settings of PHP that let a session open after the headers (see Phem\Http\SessionSettings).
 * PHP changes them only before the output: each test has its own process.
 */
final class SessionSettingsTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testTheNextRequestHasTheSettingsOfBefore(): void
    {
        ini_set('session.use_cookies', '1');
        ini_set('session.cache_limiter', 'nocache');
        $settings = new SessionSettings();

        $settings->allowLateStart();
        // A stream whose next request did not reset the services: the first values stay.
        $settings->allowLateStart();
        self::assertSame(['0', ''], self::values());

        $settings->reset();
        self::assertSame(['1', 'nocache'], self::values());

        // The storage of a later request has other values: nothing to put back.
        ini_set('session.cache_limiter', 'public');
        $settings->reset();
        self::assertSame(['1', 'public'], self::values());
    }

    #[RunInSeparateProcess]
    public function testAnOpenSessionKeepsItsSettings(): void
    {
        ini_set('session.use_cookies', '1');
        ini_set('session.save_path', sys_get_temp_dir());
        session_start();

        try {
            new SessionSettings()->allowLateStart();
            self::assertSame('1', \ini_get('session.use_cookies'), 'PHP would refuse the change with a warning');
        } finally {
            session_destroy();
        }
    }

    /**
     * @return array{string|false, string|false}
     */
    private static function values(): array
    {
        return [\ini_get('session.use_cookies'), \ini_get('session.cache_limiter')];
    }
}
