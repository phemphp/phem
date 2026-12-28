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
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Closes the session of a request before a slow handler: PHP gives a session file to one request
 * at a time, so the other requests of the user would wait for the handler. The handler can still
 * use the session, which opens again then.
 *
 * At the end of the request, Symfony writes the security token in the session. After a logout in
 * another tab, this would open a new session with the user in it. So the token goes to the session
 * only when the handler changed it (a login, a logout, a new password).
 */
final class SessionRelease
{
    /**
     * The request attribute that tells the firewall of Symfony to write the token (see
     * Symfony\Component\Security\Http\Firewall\ContextListener).
     */
    private const FIREWALL = '_security_firewall_run';

    /**
     * The request attribute of a request whose session closed.
     */
    private const RELEASED = '_phem_session_released';

    /**
     * @param TokenStorageInterface|null $tokens the storage that does not count the reads of the session
     */
    public function __construct(
        private readonly ?TokenStorageInterface $tokens = null,
    ) {
    }

    /**
     * Whether the session of the request closed, and nothing opened it again: a read of it would
     * open it, and wait for the other requests of the user.
     */
    public static function isReleased(Request $request): bool
    {
        return $request->attributes->has(self::RELEASED) && $request->hasSession() && !$request->getSession()->isStarted();
    }

    /**
     * Runs the handler with the session closed.
     *
     * @template T
     *
     * @param \Closure(): T $handler
     *
     * @return T
     */
    public function during(Request $request, \Closure $handler): mixed
    {
        // A lazy firewall reads the user from the session at the first use: now, not in the handler.
        $token = $this->tokens?->getToken();
        if (!$this->close($request)) {
            return $handler();
        }

        $firewall = $request->attributes->get(self::FIREWALL);
        $request->attributes->remove(self::FIREWALL);
        $before = null !== $firewall ? serialize($token) : null;

        try {
            return $handler();
        } finally {
            if (null !== $firewall && $this->keepsToken($request, (string) $firewall, $token, $before)) {
                $request->attributes->set(self::FIREWALL, $firewall);
            }
        }
    }

    /**
     * Saves and closes the session. A session that the browser does not have yet stays open: the
     * session listener of Symfony sends its cookie at the end of the request.
     */
    private function close(Request $request): bool
    {
        if (!$request->hasSession(true)) {
            return false;
        }

        $session = $request->getSession();
        if (!$session->isStarted() || $session->getId() !== $request->cookies->get($session->getName())) {
            return false;
        }

        $session->save();
        $request->attributes->set(self::RELEASED, true);

        return true;
    }

    /**
     * Whether the token goes to the session: another token (a login or a logout), or the same one
     * with a change of its user, when the session still has the user.
     *
     * @param string $key the key of the token in the session
     */
    private function keepsToken(Request $request, string $key, mixed $token, ?string $before): bool
    {
        $now = $this->tokens?->getToken();
        if ($now !== $token) {
            return true;
        }

        return serialize($now) !== $before && $request->getSession()->has($key);
    }
}
