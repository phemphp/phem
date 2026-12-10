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

namespace Phem\Test\Internal;

use Phem\Handler\ObjectIdentifier;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

/**
 * Loads the user of a token again with the user provider of the firewall of the token, as the
 * ContextListener does at the start of a request. The roles of the token stay. A user that no
 * provider knows (a user of the test that is not in the database) and a new user entity that has
 * no identifier yet stay as they are.
 *
 * @internal
 */
final class UserRefresher
{
    public function __construct(
        private readonly ?FirewallUserProviders $providers = null,
        private readonly ?ObjectIdentifier $identifier = null,
    ) {
    }

    public function refresh(?TokenInterface $token): void
    {
        $user = $token?->getUser();

        // A token of a firewall: the tokens of Symfony and the token of a test.
        if (null === $token || null === $user || null === $this->providers || !method_exists($token, 'getFirewallName') || $this->isNew($user)) {
            return;
        }

        $firewall = $token->getFirewallName();
        $users = \is_string($firewall) ? $this->providers->get($firewall) : null;

        if (null === $users || !$users->supportsClass($user::class)) {
            return;
        }

        try {
            $token->setUser($users->refreshUser($user));
        } catch (UnsupportedUserException|UserNotFoundException) {
            // A user that no provider knows stays.
        }
    }

    // A new entity is not in the database yet: no provider can load it again.
    private function isNew(object $user): bool
    {
        $id = $this->identifier?->identify($user);

        return null !== $id && ([] === $id || \in_array(null, $id, true));
    }
}
