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

use Phem\Test\Internal\TestLogin;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionFactory;
use Symfony\Component\HttpFoundation\Session\Storage\MockFileSessionStorageFactory;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class TestLoginTest extends TestCase
{
    public function testTheTokenNeedsTheSecurityBundle(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A test with a user needs the security of Symfony: install symfony/security-bundle.');

        new TestLogin(null)->token(new InMemoryUser('Ada', 'ada'), 'main');
    }

    public function testTheSessionCookieNeedsTheSecurityBundle(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A test with a user needs the security of Symfony: install symfony/security-bundle.');

        new TestLogin(null, self::sessions())->sessionCookie(new InMemoryUser('Ada', 'ada'), 'main');
    }

    public function testTheSessionCookieNeedsASession(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('visit() with a user needs a session: enable framework.session.');

        new TestLogin(new TokenStorage())->sessionCookie(new InMemoryUser('Ada', 'ada'), 'main');
    }

    public function testTheTokenHasTheRolesAndTheFirewallOfTheUser(): void
    {
        $token = new TestLogin(new TokenStorage())->token(new InMemoryUser('Ada', 'ada', ['ROLE_EDITOR']), 'admin');

        self::assertSame(['ROLE_EDITOR'], $token->getRoleNames());
        self::assertSame('Ada', $token->getUserIdentifier());
    }

    public function testAUserThatCannotBeSerializedFailsWithAHint(): void
    {
        $user = new class implements UserInterface {
            public \Closure $relation;

            public function __construct()
            {
                $this->relation = static fn (): null => null;
            }

            public function getRoles(): array
            {
                return [];
            }

            public function getUserIdentifier(): string
            {
                return 'Ada';
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('is not serializable. Implement "__serialize()"/"__unserialize()"');

        new TestLogin(new TokenStorage(), self::sessions())->sessionCookie($user, 'main');
    }

    private static function sessions(): SessionFactory
    {
        return new SessionFactory(new RequestStack(), new MockFileSessionStorageFactory(sys_get_temp_dir().'/phem-test-login'));
    }
}
