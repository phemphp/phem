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

namespace Phem\EventListener;

use Phem\Cache\PageCacheTags;
use Phem\Http\SessionUse;
use Phem\Stream\Subscription;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The response of a page with #[Cache] (see Phem\Attribute\Cache), after the session listener
 * of Symfony: `Cache-Control: public, s-maxage=<maxAge>` and the header of its cache tags. A
 * page that a shared cache must not keep (it read the session, a stateless firewall authenticated its request, it sets a cookie, or it gets private updates)
 * throws in debug mode, and stays private with an error in the log in production.
 */
final class CachedPageListener
{
    /**
     * @param string                     $header      the header of the cache tags (`phem.cache.tags_header`)
     * @param string                     $separator   the separator of the cache tags in the header (`phem.cache.tags_separator`)
     * @param int                        $stateMaxAge the `phem.state_max_age` option
     * @param TokenStorageInterface|null $tokens      the token storage of Symfony that does not track the session use
     */
    public function __construct(
        private readonly ?Subscription $subscription = null,
        private readonly string $header = 'Surrogate-Key',
        private readonly string $separator = ', ',
        private readonly int $stateMaxAge = 3600,
        private readonly bool $debug = false,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?TokenStorageInterface $tokens = null,
    ) {
    }

    /**
     * @throws \LogicException in debug mode, when a shared cache must not keep the page
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $cached = $event->isMainRequest() ? PageCacheTags::fromRequest($request) : null;
        if (null === $cached) {
            return;
        }

        $response = $event->getResponse();
        if (200 !== $response->getStatusCode() || !\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return;
        }

        [$cache, $tags] = $cached;
        $page = (string) $request->attributes->get('_phem_page');

        if (SessionUse::used($request)) {
            $this->refuse(\sprintf('The page "%s" has #[Cache], but it read the session, so Symfony made its response private. Remove the session read: show the data of the user in a <Suspense lazy>.', $page));

            return;
        }

        if ($this->authenticated($request)) {
            $this->refuse(\sprintf('The page "%s" has #[Cache], but a stateless firewall authenticated the request: the response can show the data of one user, and a shared cache must not keep it. Remove #[Cache], or keep the page out of the stateless firewalls.', $page));

            return;
        }

        if (null !== $this->subscription && $this->subscription->isPrivate() && [] !== $request->attributes->get(Subscription::ATTRIBUTE, [])) {
            $this->refuse(\sprintf('The page "%s" has #[Cache] and gets updates (#[Broadcast] on the page or on a component), but the updates are private (phem.mercure.subscriber_key): its response sets the cookie of the hub for one visitor, and a shared cache must not keep it. Remove #[Cache], or use public updates.', $page));

            return;
        }

        $cookies = array_map(static fn (Cookie $cookie): string => $cookie->getName(), $response->headers->getCookies());
        if ([] !== $cookies) {
            $this->refuse(\sprintf('The page "%s" has #[Cache], but its response sets the cookies "%s" for one visitor, and a shared cache must not keep them. Set the cookies on another response.', $page, implode('", "', $cookies)));

            return;
        }

        // A visitor that gets the last copy has half of the age of a state to use the page.
        if ($this->stateMaxAge > 0 && $cache->maxAge > intdiv($this->stateMaxAge, 2)) {
            $this->refuse(\sprintf('The page "%s" has #[Cache(maxAge: %d)], but a state is valid for %d seconds (phem.state_max_age): a visitor that gets an old copy has a state that the server soon rejects, and the next event reloads the page. Give a maxAge of %d or less (half of phem.state_max_age).', $page, $cache->maxAge, $this->stateMaxAge, intdiv($this->stateMaxAge, 2)));

            return;
        }

        $response->headers->set('Cache-Control', 'public, s-maxage='.$cache->maxAge);
        $response->headers->set($this->header, implode($this->separator, $tags));
    }

    /**
     * Whether a stateless firewall authenticated the request (the `_stateless` attribute that
     * Symfony sets): the response can show the data of one user, and Symfony does not make it
     * private. The token of a stateful firewall is not read: a lazy firewall would log the user in
     * now, after the session listener. SessionUse covers the page that reads it.
     */
    private function authenticated(Request $request): bool
    {
        if (null === $this->tokens || !$request->attributes->getBoolean('_stateless')) {
            return false;
        }

        // A lazy stateless firewall authenticates now: a failure counts as an authenticated request.
        try {
            return null !== $this->tokens->getToken()?->getUser();
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @throws \LogicException in debug mode
     */
    private function refuse(string $message): void
    {
        if ($this->debug) {
            throw new \LogicException($message);
        }

        $this->logger?->error($message);
    }
}
