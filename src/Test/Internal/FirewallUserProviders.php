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

use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Gets the user provider of a firewall from the container, as the ContextListener of the
 * firewall gets it: the provider of the firewall, or all the providers when the firewall names
 * none. It gets each provider only when a user must be loaded again.
 *
 * @internal
 */
final class FirewallUserProviders
{
    /** @var array<string, UserProviderInterface<UserInterface>|null> */
    private array $providers = [];

    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * @return UserProviderInterface<UserInterface>|null
     *
     * @throws \LogicException when the app has no firewall with this name
     */
    public function get(string $firewall): ?UserProviderInterface
    {
        if (\array_key_exists($firewall, $this->providers)) {
            return $this->providers[$firewall];
        }

        $firewalls = $this->container->hasParameter('security.firewalls') ? $this->container->getParameter('security.firewalls') : null;

        if (\is_array($firewalls) && !\in_array($firewall, $firewalls, true)) {
            throw new \LogicException(\sprintf('The app has no firewall "%s" (it has "%s"). Check the "firewall" argument of mount().', $firewall, implode('", "', $firewalls)));
        }

        $config = $this->service('security.firewall.map.config.'.$firewall);
        $id = $config instanceof FirewallConfig ? $config->getProvider() : null;
        $users = $this->service($id ?? 'security.user_providers');

        return $this->providers[$firewall] = $users instanceof UserProviderInterface ? $users : null;
    }

    private function service(string $id): ?object
    {
        return $this->container->has($id) ? $this->container->get($id) : null;
    }
}
