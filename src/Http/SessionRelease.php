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
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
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
     * The request attribute with the id of the session that the browser has after the headers of a
     * streamed answer, or an empty string.
     */
    private const SENT = '_phem_session_sent';

    /**
     * @param TokenStorageInterface|null $tokens the storage that does not count the reads of the session
     */
    public function __construct(
        private readonly ?TokenStorageInterface $tokens = null,
        private readonly SessionSettings $settings = new SessionSettings(),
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
     * The id of the session that the browser has, when the headers of the answer went before the
     * handler: an empty string for no session, and null when the headers did not go yet. A session
     * that opens after them can have another id, which the browser does not get.
     */
    public static function sentId(Request $request): ?string
    {
        $id = $request->attributes->get(self::SENT);

        return \is_string($id) ? $id : null;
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
     * Closes the session before the headers of a streamed answer, whose handler runs after them.
     * The session listener of Symfony closes a session that the browser does not have yet, and
     * sends its cookie with these headers.
     */
    public function beforeHeaders(Request $request): void
    {
        // The lazy firewall reads the user from the session now, not in the handler.
        $this->tokens?->getToken();
        $closed = $this->close($request) || !$request->hasSession(true) || !$request->getSession()->isStarted();
        $request->attributes->set(self::RELEASED, true);

        if ($closed) {
            $request->attributes->remove(self::FIREWALL);
        }
    }

    /**
     * Lets the handler open the session after the headers (see SessionSettings). Call it after
     * beforeHeaders() and the session listener of Symfony, which sets the cookie of the response.
     */
    public function onHeaders(Request $request, Response $response): void
    {
        if (!$request->attributes->has(self::RELEASED) || !$request->hasSession()) {
            return;
        }

        // The storage sets its options now: it cannot after the headers.
        $session = $request->getSession();
        if ($session->isStarted()) {
            $session->save();
        }

        $request->attributes->set(self::SENT, self::idAfter($request, $response, $session->getName()));
        $this->settings->allowLateStart();
    }

    /**
     * Runs the handler of a streamed answer, after onHeaders(). The handler can open the session of
     * the browser. With no session in the browser, it can only read an empty one: the cookie of a
     * new session cannot go any more.
     *
     * @template T
     *
     * @param \Closure(): T $handler
     *
     * @return T
     *
     * @throws \LogicException when the handler wrote in a session that the browser does not have
     */
    public function afterHeaders(Request $request, \Closure $handler): mixed
    {
        $result = $handler();

        if ('' === self::sentId($request) && $request->hasSession(true) && self::hasData($request->getSession())) {
            throw new \LogicException('An #[Async, Streamed] handler cannot start a session: its cookie goes with the headers, before the handler runs. Write a first value in the session in a normal handler, which calls this one with `$reply->then()`.');
        }

        return $result;
    }

    /**
     * The id of the session cookie that the browser has after the response.
     */
    private static function idAfter(Request $request, Response $response, string $name): string
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return (string) $cookie->getValue();
            }
        }

        return (string) $request->cookies->get($name, '');
    }

    /**
     * Whether the session has a value, without starting it.
     */
    private static function hasData(SessionInterface $session): bool
    {
        return $session instanceof Session ? !$session->isEmpty() : $session->isStarted() && [] !== $session->all();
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
