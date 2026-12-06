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
 * Whether a stateless firewall authenticated a request (the `_stateless` attribute that Symfony
 * sets): the response can show the data of one user, and Symfony does not make it private. The
 * token of a stateful firewall is not read: a lazy firewall would log the user in now, after the
 * session listener. SessionUse covers the page that reads it.
 */
final class StatelessAuthentication
{
    /**
     * @param TokenStorageInterface|null $tokens the token storage of Symfony that does not track the session use
     */
    public function __construct(
        private readonly ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function authenticated(Request $request): bool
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
}
