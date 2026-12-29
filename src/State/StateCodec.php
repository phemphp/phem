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

namespace Phem\State;

use Phem\Http\SessionRelease;
use Phem\Metadata\ComponentMetadata;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Signs the state that the browser keeps, so a client cannot forge it. A signature is valid
 * only for its page component, and only for a time (the maximum age).
 *
 * A signature does not make a state trusted: the browser can send back any state that the
 * server signed for the page before. Keep limits and security decisions in the database or the
 * session, not in #[State].
 *
 * The state of a page with #[Cache] is not bound to the session: a shared cache gives the same
 * state to all the visitors.
 */
final class StateCodec
{
    /**
     * The most HMACs of a signature: one for each session that the browser can have.
     */
    private const MAX_MACS = 2;

    /**
     * @param string                 $secret      the `phem.secret` option (by default `kernel.secret`, from APP_SECRET)
     * @param int                    $maxAge      the `phem.state_max_age` option: the seconds that a signature is valid, 0 for no limit
     * @param bool                   $bindSession the `phem.state_bind_session` option
     * @param (\Closure(): int)|null $clock       the time now (tests)
     */
    public function __construct(
        private readonly string $secret,
        private readonly int $maxAge = 3600,
        private readonly bool $bindSession = true,
        private readonly ?\Closure $clock = null,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
        if ('' === $secret) {
            throw new \InvalidArgumentException('Phem needs a secret to sign the browser state: set APP_SECRET (framework.secret) or the phem.secret option.');
        }
    }

    /**
     * @param array<string, mixed> $state
     * @param Request|null         $request the request, for `bind_session`
     *
     * @return array{0: string, 1: string} the JSON and its signature: the time and an HMAC for each
     *                                     session that the browser can have after the response
     */
    public function encode(array $state, string $page, ?Request $request = null): array
    {
        $json = StateJson::encode($state);

        return [$json, $this->signature($json, $page, $request)];
    }

    /**
     * A new signature of the same JSON text, with the time of now. The browser compares the text
     * with the JSON that it has: a decode and an encode can give other text (for example the
     * order of the keys, or a float).
     *
     * @param Request|null $request the request, for `bind_session`: the decode and the new signature
     *
     * @return string|null null when the signature is not valid, or too old
     *
     * @throws \JsonException when the JSON is not valid
     */
    public function renew(string $json, string $signature, string $page, ?Request $request = null): ?string
    {
        if (null === $this->decode($json, $signature, $page, $request)) {
            return null;
        }

        return $this->signature($json, $page, $request);
    }

    /**
     * @return array<string, mixed>|null null when the signature is not valid, or too old
     */
    public function decode(string $json, string $signature, string $page, ?Request $request = null): ?array
    {
        $parts = explode('.', $signature, self::MAX_MACS + 2);
        $issuedAt = array_shift($parts);
        if (!ctype_digit($issuedAt) || [] === $parts || \count($parts) > self::MAX_MACS || !$this->matches($parts, $json, $page, (int) $issuedAt, $request)) {
            return null;
        }

        if ($this->maxAge > 0 && $this->now() - (int) $issuedAt > $this->maxAge) {
            return null;
        }

        $state = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

        return \is_array($state) ? $state : null;
    }

    /**
     * Whether a signature is older than the maximum age. A value that is not a signature is not
     * too old: decode() rejects it.
     */
    public function isTooOld(string $signature): bool
    {
        $issuedAt = explode('.', $signature, 2)[0];

        return $this->maxAge > 0 && ctype_digit($issuedAt) && $this->now() - (int) $issuedAt > $this->maxAge;
    }

    /**
     * Whether an HMAC of the signature is for a session that the request has.
     *
     * @param list<string> $macs
     */
    private function matches(array $macs, string $json, string $page, int $issuedAt, ?Request $request): bool
    {
        foreach ($this->receivedSessions($page, $request) as $session) {
            $expected = $this->sign($json, $page, $issuedAt, $session);

            foreach ($macs as $mac) {
                if (hash_equals($expected, $mac)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The time of now and an HMAC for each session that the browser can have after the response.
     */
    private function signature(string $json, string $page, ?Request $request): string
    {
        $issuedAt = $this->now();
        $macs = array_map(fn (string $session): string => $this->sign($json, $page, $issuedAt, $session), $this->signedSessions($page, $request));

        return $issuedAt.'.'.implode('.', $macs);
    }

    private function sign(string $json, string $page, int $issuedAt, string $session): string
    {
        return hash_hmac('sha256', $page."\n".$issuedAt."\n".$session."\n".$json, $this->secret);
    }

    /**
     * The sessions of a new signature, with `bind_session`: the session that the browser has
     * after the response. It does not start a session. A page with #[Cache] has no session.
     *
     * - A streamed answer that sent its headers: the id that the browser got, or none (see
     *   SessionRelease::sentId()).
     * - A session that the request did not start: the id in the session cookie, or none.
     * - A session with data: its id. Symfony sends its cookie.
     * - A session that the request started and that is empty now (a render that only reads it,
     *   or a session that expired on the server): its id and none. Symfony sends no cookie for an
     *   empty session, and clears the cookie of an empty one, but a listener of the response can
     *   still put data in it (the security token of a remember-me login).
     *
     * @return non-empty-list<string>
     */
    private function signedSessions(string $page, ?Request $request): array
    {
        if (!$this->binds($page, $request)) {
            return [''];
        }

        $sent = SessionRelease::sentId($request);
        if (null !== $sent) {
            return [$sent];
        }

        $session = $request->getSession();
        if (!$session->isStarted()) {
            return [(string) $request->cookies->get($session->getName(), '')];
        }

        if (!self::isEmpty($session)) {
            return [$session->getId()];
        }

        return array_values(array_unique([$session->getId(), '']));
    }

    /**
     * The sessions of the browser that sent the request: the id in its session cookie (or none),
     * and the id of the session that the request started. A listener of the request can change
     * the id before the event (the remember-me login of a firewall).
     *
     * @return non-empty-list<string>
     */
    private function receivedSessions(string $page, ?Request $request): array
    {
        if (!$this->binds($page, $request)) {
            return [''];
        }

        $session = $request->getSession();
        $cookie = (string) $request->cookies->get($session->getName(), '');

        return $session->isStarted() ? array_values(array_unique([$cookie, $session->getId()])) : [$cookie];
    }

    /**
     * @phpstan-assert-if-true Request $request
     */
    private function binds(string $page, ?Request $request): bool
    {
        // A page with ":" is not a class (see PersistedState): it has no #[Cache]. Its name can
        // come from the browser, so it does not go in the cache of the metadata.
        return $this->bindSession && null !== $request && $request->hasSession() && (str_contains($page, ':') || null === $this->metadata->cache($page));
    }

    /**
     * As Symfony's session listener: it keeps the cookie of a session only when the session has
     * data. The listener also checks `$_SESSION`, after the save that removes the empty bags:
     * during the render, `$_SESSION` still has them.
     */
    private static function isEmpty(SessionInterface $session): bool
    {
        return $session instanceof Session ? $session->isEmpty() : [] === $session->all();
    }

    private function now(): int
    {
        return null !== $this->clock ? ($this->clock)() : time();
    }
}
