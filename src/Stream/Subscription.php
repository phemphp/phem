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

namespace Phem\Stream;

use Phem\Dom\Attributes;
use Phem\Http\Prefetch;
use Phem\Rendering\Fiber;
use Phem\Rendering\Tree;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The connection of a page with #[Broadcast], or with a component with #[Broadcast], to the
 * Mercure hub. With a subscriber key, the updates are private, and the response sets the cookie
 * of the hub with an access token for the topics (see SubscriberToken).
 */
final class Subscription
{
    /**
     * The request attribute with the topics of the page, for the cookie (see cookie()).
     */
    public const ATTRIBUTE = '_phem_topics';

    /**
     * The topics of a cookie: a browser keeps a cookie of 4 KB at most. The newest topics stay.
     */
    private const MAX_TOPICS = 30;

    public function __construct(
        private readonly Topics $topics,
        private readonly ?SubscriberToken $tokens = null,
        private readonly string $hub = '/.well-known/mercure',
        private readonly string $cookie = '__Secure-mercure_access_token',
        private readonly ?LoggerInterface $logger = null,
        private readonly bool $frankenphpOnly = true,
        private readonly string $sapi = \PHP_SAPI,
    ) {
    }

    /**
     * Whether the updates are private (see the class).
     */
    public function isPrivate(): bool
    {
        return null !== $this->tokens;
    }

    /**
     * The components with #[Broadcast] of a page render.
     *
     * @return list<string>
     */
    public function components(Tree $tree): array
    {
        return $this->topics->components(array_map(static fn (Fiber $fiber): string => $fiber->fqcn, $tree->rendered()));
    }

    /**
     * The components with #[Broadcast] of the first render that rendered again in an event, in
     * one of its trees (the trees of its rounds of listeners, see Phem\Listener\ListenerRounds).
     * Only they passed the access rules of the request: the topics of the others keep their
     * expiry.
     *
     * @param list<string> $subscribed the components of the signed state (see PageState::$subscribed)
     *
     * @return list<string>
     */
    public function rendered(array $subscribed, Tree ...$trees): array
    {
        $rendered = [];
        foreach ($trees as $tree) {
            $rendered = [...$rendered, ...$this->components($tree)];
        }

        return array_values(array_intersect($subscribed, $rendered));
    }

    /**
     * The `data-phem-stream-value` attribute of the root element of a page, or '' when nothing
     * subscribes. The response gets the cookie of the topics (see cookie()).
     *
     * @param array<string, mixed> $values     the #[Path] route values of the page
     * @param list<string>         $components the components with #[Broadcast] of the page (see components())
     * @param array<string, mixed> $props      the resolved #[Path] props of the page (see Topics::ofPage())
     */
    public function attribute(string $page, array $values, Request $request, array $components = [], array $props = []): string
    {
        $topics = $this->renew($page, $values, $request, $components, $props);
        if ([] === $topics) {
            return '';
        }

        if ($this->frankenphpOnly && 'frankenphp' !== $this->sapi) {
            $this->logger?->warning('The page "{page}" has #[Broadcast], but it gets no updates: only a request of FrankenPHP publishes them, and this server is "{sapi}". Run the application with FrankenPHP, with the `mercure` directive in its Caddyfile, or set the phem.mercure.publisher_key and phem.mercure.publish_url options to publish with the HTTP API of a hub.', ['page' => $page, 'sapi' => $this->sapi]);
        }

        $query = implode('&', array_map(static fn (string $topic): string => 'match='.rawurlencode($topic), $topics));

        return (string) Attributes::attr('data-phem-stream-value', $this->hub.(str_contains($this->hub, '?') ? '&' : '?').$query);
    }

    /**
     * Asks for the cookie of the topics of a page in the response of the request. Returns the
     * topics, or none when nothing subscribes.
     *
     * @param array<string, mixed> $values
     * @param list<string>         $components the components with #[Broadcast] of the page
     * @param array<string, mixed> $props      the resolved #[Path] props of the page
     *
     * @return list<string>
     */
    public function renew(string $page, array $values, Request $request, array $components = [], array $props = []): array
    {
        $topics = $this->topics->ofPage($page, $values, $components, $props);
        if ([] !== $topics) {
            $request->attributes->set(self::ATTRIBUTE, $topics);
        }

        return $topics;
    }

    /**
     * The cookie for the response of a request that renew() saw, or null: no page with
     * #[Broadcast], public updates, a token that is still fresh, or a "__Secure-" or "__Host-"
     * cookie on plain HTTP (the browser rejects it).
     */
    public function cookie(Request $request): ?Cookie
    {
        $topics = $request->attributes->get(self::ATTRIBUTE);
        if (null === $this->tokens || !\is_array($topics) || [] === $topics) {
            return null;
        }

        $topics = array_values(array_filter($topics, \is_string(...)));
        $audience = $this->audience($request);
        $subject = self::subject($request);
        $old = $request->cookies->get($this->cookie);
        $kept = \is_string($old) ? $this->tokens->grants($old, $audience, $subject) : [];

        if (\is_string($old) && [] === array_diff($topics, array_keys($kept)) && $this->tokens->isFresh($old, $audience, $subject)) {
            return null;
        }

        $kept = array_filter($kept, $this->tokens->isFreshExpiry(...));
        $granted = $this->tokens->grant($topics);
        $all = \count($granted + $kept);
        if ($all > self::MAX_TOPICS) {
            $this->logger?->debug('The cookie of the Mercure hub keeps {max} topics: the browser gets no update of the {dropped} oldest ones.', ['max' => self::MAX_TOPICS, 'dropped' => $all - self::MAX_TOPICS]);
        }

        // A visit: its topics go first. A prefetch: Turbo keeps one prefetched page, and shows it
        // with no new request, so its topics must fit. They go last, in the place of the oldest
        // topics: the next prefetch takes their place, and the prefetches of many links push out
        // the topics of one prefetch at most, not the topics of the open pages.
        $grants = Prefetch::is($request)
            ? \array_slice(array_diff_key($kept, $granted), 0, max(0, self::MAX_TOPICS - \count($granted)), true) + $granted
            : $granted + $kept;

        // A browser keeps a Secure cookie only from a secure origin: HTTPS, or localhost.
        $secure = $request->isSecure() || \in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true) || str_ends_with($request->getHost(), '.localhost');

        // A prefixed cookie must be Secure: the browser rejects it on plain HTTP, so it is not sent.
        $prefix = str_starts_with($this->cookie, '__Host-') ? '__Host-' : (str_starts_with($this->cookie, '__Secure-') ? '__Secure-' : null);
        if (!$secure && null !== $prefix) {
            $this->logger?->warning('The browser rejects the cookie "{cookie}" of the Mercure hub on "{host}" (plain HTTP), so phem does not send it: set phem.mercure.cookie_name and the `cookie_name` of the hub to a name with no "{prefix}" prefix, or use HTTPS.', ['cookie' => $this->cookie, 'host' => $request->getHost(), 'prefix' => $prefix]);

            return null;
        }

        // A "__Host-" cookie must have the path "/": the browser rejects it on another path.
        $path = (string) parse_url($this->hub, \PHP_URL_PATH);
        if ('' === $path || '__Host-' === $prefix) {
            $path = '/';
        }

        return Cookie::create($this->cookie)
            ->withValue($this->tokens->create(\array_slice($grants, 0, self::MAX_TOPICS, true), $audience, $subject))
            ->withPath($path)
            ->withSecure($secure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_STRICT);
    }

    /**
     * The subject of a token: a hash of the session id, or '' with no session. The id of a
     * session that started in this request wins (a login migrates it).
     */
    private static function subject(Request $request): string
    {
        if (!$request->hasSession()) {
            return '';
        }

        $session = $request->getSession();
        $id = $session->isStarted() ? $session->getId() : $request->cookies->get($session->getName());

        return \is_string($id) && '' !== $id ? hash('xxh128', $id) : '';
    }

    /**
     * The URL of the hub as the browser connects to it: the audience of the token.
     */
    private function audience(Request $request): string
    {
        $url = strtok($this->hub, '?');
        $url = false !== $url ? $url : $this->hub;

        return str_starts_with($url, '/') ? $request->getSchemeAndHttpHost().$url : $url;
    }
}
