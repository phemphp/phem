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

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The security token of one mounted component, as the session of its browser keeps it between
 * two requests. Two mounted components of one test have their own user, and the token storage
 * gets the token of the test back after each render and each event.
 *
 * @internal
 */
final class ComponentToken
{
    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private ?TokenInterface $token = null,
        private readonly UserRefresher $users = new UserRefresher(),
    ) {
    }

    /**
     * Runs the callback with the token of the component in the storage. The reset of the
     * services before the callback does not remove it, and its user is loaded again with the user
     * provider of the firewall after the reset, as at the start of a request. A token that the callback sets (a
     * handler that calls Security::login() or Security::logout()) stays for the next events.
     *
     * @template T
     *
     * @param \Closure(): T $callback
     *
     * @return T
     */
    public function run(\Closure $callback, ?ResetInterface $resetter = null): mixed
    {
        $test = $this->tokens->getToken();
        $started = false;

        try {
            if (null !== $resetter) {
                $resetter->reset();
                $this->users->refresh($this->token);
            }

            $this->tokens->setToken($this->token);
            $started = true;

            return $callback();
        } finally {
            // A reset that fails keeps the token of the component.
            if ($started) {
                $this->token = $this->tokens->getToken();
            }

            $this->tokens->setToken($test);
        }
    }
}
