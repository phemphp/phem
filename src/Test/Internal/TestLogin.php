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

use Symfony\Bundle\FrameworkBundle\Test\TestBrowserToken;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Makes the token of a test user, as KernelBrowser::loginUser() does: mount() keeps it for the
 * component (see ComponentToken), and visit() saves it in a new session.
 *
 * @internal
 */
final class TestLogin
{
    public function __construct(
        private readonly ?TokenStorageInterface $tokens,
        private readonly ?SessionFactoryInterface $sessions = null,
    ) {
    }

    /**
     * The token of the user, as KernelBrowser::loginUser() makes it.
     */
    public function token(UserInterface $user, string $firewall): TokenInterface
    {
        if (null === $this->tokens) {
            throw new \LogicException('A test with a user needs the security of Symfony: install symfony/security-bundle.');
        }

        return new TestBrowserToken($user->getRoles(), $user, $firewall);
    }

    /**
     * Saves the token of the user in a new session, and returns the cookie of the session.
     *
     * @return array<string, string> name => value
     */
    public function sessionCookie(UserInterface $user, string $firewall): array
    {
        $token = $this->token($user, $firewall);

        if (null === $this->sessions) {
            throw new \LogicException('visit() with a user needs a session: enable framework.session.');
        }

        $session = $this->sessions->createSession();

        try {
            $session->set('_security_'.$firewall, serialize($token));
        } catch (\Throwable $e) {
            $hint = method_exists($user, '__serialize')
                ? 'Review the "__serialize()" implementation to exclude any fields that cannot or should not be persisted there'
                : 'Implement "__serialize()"/"__unserialize()" to control what is serialized into the session, and exclude any fields that should not be persisted there';

            throw new \LogicException(\sprintf('Cannot store the security token in the session: the user object of class "%s" (or one of its referenced objects) is not serializable. %s (e.g. Doctrine relations).', $user::class, $hint), 0, $e);
        }

        $session->save();

        return [$session->getName() => $session->getId()];
    }
}
