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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;

/**
 * Whether a request used its session: the rule of the session listener of Symfony
 * (AbstractSessionListener), which makes the response private.
 */
final class SessionUse
{
    public static function used(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $session = $request->getSession();

        return $session instanceof Session ? 0 !== $session->getUsageIndex() : $session->isStarted();
    }
}
