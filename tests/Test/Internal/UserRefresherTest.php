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

namespace Phem\Tests\Test\Internal;

use Phem\Handler\ObjectIdentifier;
use Phem\Test\Internal\FirewallUserProviders;
use Phem\Test\Internal\UserRefresher;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Test\TestBrowserToken;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class UserRefresherTest extends TestCase
{
    public function testTheUserOfTheTokenIsLoadedAgain(): void
    {
        $user = new InMemoryUser('Ada', null);
        $token = new TestBrowserToken(['ROLE_EDITOR'], $user, 'main');

        self::refresher()->refresh($token);

        $loaded = $token->getUser();
        self::assertInstanceOf(InMemoryUser::class, $loaded);
        self::assertNotSame($user, $loaded);
        self::assertSame('ada', $loaded->getPassword());
        self::assertSame(['ROLE_EDITOR'], $token->getRoleNames());
    }

    public function testTheUserIsLoadedWithTheProviderOfTheFirewallOfTheToken(): void
    {
        $user = new InMemoryUser('Root', null);
        $token = new TestBrowserToken([], $user, 'admin');

        self::refresher()->refresh($token);

        $loaded = $token->getUser();
        self::assertInstanceOf(InMemoryUser::class, $loaded);
        self::assertSame('root', $loaded->getPassword());
    }

    public function testAUserThatTheProviderDoesNotKnowStays(): void
    {
        // The provider of `main` does not know Root, only the provider of `admin` does.
        $user = new InMemoryUser('Root', null);
        $token = new TestBrowserToken([], $user, 'main');

        self::refresher()->refresh($token);

        self::assertSame($user, $token->getUser());
    }

    public function testAUserOfAClassThatTheProviderDoesNotSupportStays(): void
    {
        $user = new class implements UserInterface {
            public function getRoles(): array
            {
                return [];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'Ada';
            }
        };
        $token = new TestBrowserToken([], $user, 'main');

        self::refresher()->refresh($token);

        self::assertSame($user, $token->getUser());
    }

    public function testANewUserEntityIsNotLoadedAgain(): void
    {
        // As the EntityUserProvider, that throws for a user entity with no identifier.
        $users = new class implements UserProviderInterface {
            public function refreshUser(UserInterface $user): UserInterface
            {
                throw new \InvalidArgumentException('No identifier.');
            }

            public function supportsClass(string $class): bool
            {
                return true;
            }

            public function loadUserByIdentifier(string $identifier): UserInterface
            {
                throw new \LogicException('Not used.');
            }
        };
        $identifier = new class implements ObjectIdentifier {
            public function identify(object $value): array
            {
                return ['id' => null];
            }
        };
        $user = new InMemoryUser('Ada', null);
        $token = new TestBrowserToken([], $user, 'main');

        new UserRefresher(new FirewallUserProviders(self::container(main: $users)), $identifier)->refresh($token);

        self::assertSame($user, $token->getUser());
    }

    public function testAnErrorOfTheProviderIsNotHidden(): void
    {
        $users = new class implements UserProviderInterface {
            public function refreshUser(UserInterface $user): UserInterface
            {
                throw new \InvalidArgumentException('A bug of the provider.');
            }

            public function supportsClass(string $class): bool
            {
                return true;
            }

            public function loadUserByIdentifier(string $identifier): UserInterface
            {
                throw new \LogicException('Not used.');
            }
        };
        $token = new TestBrowserToken([], new InMemoryUser('Ada', null), 'main');

        $this->expectExceptionObject(new \InvalidArgumentException('A bug of the provider.'));

        new UserRefresher(new FirewallUserProviders(self::container(main: $users)))->refresh($token);
    }

    public function testAnUnknownFirewallThrows(): void
    {
        $token = new TestBrowserToken([], new InMemoryUser('Ada', null), 'admn');

        $this->expectExceptionObject(new \LogicException('The app has no firewall "admn" (it has "main", "admin"). Check the "firewall" argument of mount().'));

        self::refresher()->refresh($token);
    }

    public function testAFirewallWithNoProviderUsesAllTheProviders(): void
    {
        $container = self::container();
        $container->set('security.firewall.map.config.main', self::config('main', null));
        $container->set('security.user_providers', new InMemoryUserProvider(['Ada' => ['password' => 'all']]));
        $token = new TestBrowserToken([], new InMemoryUser('Ada', null), 'main');

        new UserRefresher(new FirewallUserProviders($container))->refresh($token);

        $loaded = $token->getUser();
        self::assertInstanceOf(InMemoryUser::class, $loaded);
        self::assertSame('all', $loaded->getPassword());
    }

    public function testNoTokenNoFirewallAndNoProvidersDoNothing(): void
    {
        self::refresher()->refresh(null);
        self::refresher()->refresh(new NullToken());

        $user = new InMemoryUser('Ada', null);
        $token = new TestBrowserToken([], $user, 'main');

        new UserRefresher()->refresh($token);

        self::assertSame($user, $token->getUser());
    }

    private static function refresher(): UserRefresher
    {
        return new UserRefresher(new FirewallUserProviders(self::container()));
    }

    /**
     * The services of two firewalls, each with its own provider.
     *
     * @param UserProviderInterface<UserInterface>|null $main
     */
    private static function container(?UserProviderInterface $main = null): Container
    {
        $container = new Container(new ParameterBag(['security.firewalls' => ['main', 'admin']]));
        $container->set('security.firewall.map.config.main', self::config('main', 'provider.users'));
        $container->set('security.firewall.map.config.admin', self::config('admin', 'provider.admins'));
        $container->set('provider.users', $main ?? new InMemoryUserProvider(['Ada' => ['password' => 'ada']]));
        $container->set('provider.admins', new InMemoryUserProvider(['Root' => ['password' => 'root']]));

        return $container;
    }

    private static function config(string $name, ?string $provider): FirewallConfig
    {
        return new FirewallConfig($name, 'security.user_checker', provider: $provider);
    }
}
