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

namespace Phem\Http;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The settings of PHP that stop a session after the headers: PHP does not open it then, because it
 * could not send its cookie and its cache headers. Without them, PHP opens the session of the id
 * that it has.
 *
 * PHP does not change a setting after the headers. A server that keeps PHP between two requests
 * (the worker mode of FrankenPHP) keeps the change too, and the next request would not read the
 * session cookie. So reset() puts the settings back at the start of the next request.
 */
final class SessionSettings implements ResetInterface
{
    /**
     * The values that send no header.
     */
    private const LATE = ['session.use_cookies' => '0', 'session.cache_limiter' => ''];

    /**
     * The values before allowLateStart(), by setting. Empty when they did not change.
     *
     * @var array<string, string>
     */
    private array $before = [];

    /**
     * Lets the session open after the headers. Call it before them, with the session closed.
     */
    public function allowLateStart(): void
    {
        if (!self::canChange()) {
            return;
        }

        foreach (self::LATE as $setting => $value) {
            $before = ini_set($setting, $value);
            if (false !== $before) {
                $this->before[$setting] ??= $before;
            }
        }
    }

    /**
     * Puts the settings back. Symfony calls it before it handles the next request.
     */
    public function reset(): void
    {
        if ([] === $this->before || !self::canChange()) {
            return;
        }

        foreach ($this->before as $setting => $value) {
            ini_set($setting, $value);
        }

        $this->before = [];
    }

    private static function canChange(): bool
    {
        return !headers_sent() && \PHP_SESSION_ACTIVE !== session_status();
    }
}
