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

namespace Phem\Tests\Test;

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\Scientist;
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The `user:` argument of mount() and visit(), and the token of each mounted component that stays
 * for its events (see tests/Fixtures/app/src/Ui/Access/). ScientistVoter gives each user its own
 * scientist.
 */
final class SignInTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see them).
    private const CURRENT_USER = 'App\Ui\Access\CurrentUserPage';
    private const LIKES = 'App\Ui\Access\GrantedScientistLikes';
    private const USER_SWITCH = 'App\Ui\Access\UserSwitch';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'security']);
    }

    public function testMountWithAUserRendersAndRunsEventsForTheUser(): void
    {
        $this->mount(self::CURRENT_USER, user: self::ada())
            ->assertSee('Hello Ada')
            ->assertSee('Ada 0')
            ->click('button')
            ->assertSee('Ada 1');
    }

    public function testTheIsGrantedOfAHandlerSeesTheUserOfMount(): void
    {
        $this->mount(self::LIKES, ['scientist' => new Scientist(1, 'Ada')], user: self::ada())
            ->click('#likes')
            ->click('#likes')
            ->assertState('likes', 2)
            ->assertSee('Ada: 2');
    }

    public function testTheIsGrantedOfAHandlerDeniesAnotherUser(): void
    {
        $likes = $this->mount(self::LIKES, ['scientist' => new Scientist(1, 'Ada')], user: new InMemoryUser('Marie', 'marie'));

        $this->expectException(AccessDeniedException::class);
        $likes->click('#likes');
    }

    public function testTheIsGrantedOfAHandlerDeniesAnAnonymousUser(): void
    {
        $likes = $this->mount(self::LIKES, ['scientist' => new Scientist(1, 'Ada')]);

        $this->expectException(AccessDeniedException::class);
        $likes->click('#likes');
    }

    public function testTwoMountedComponentsHaveTheirOwnUser(): void
    {
        $ada = $this->mount(self::LIKES, ['scientist' => new Scientist(1, 'Ada')], user: self::ada());
        $marie = $this->mount(self::LIKES, ['scientist' => new Scientist(2, 'Marie')], user: new InMemoryUser('Marie', 'marie'));

        $ada->click('#likes')->assertSee('Ada: 1');
        $marie->click('#likes')->assertSee('Marie: 1');
        $ada->click('#likes')->assertSee('Ada: 2');
    }

    public function testAMountWithNoUserIsAnonymousAfterAMountWithAUser(): void
    {
        $this->mount(self::USER_SWITCH, user: self::ada())->assertSee('Ada');

        $this->mount(self::USER_SWITCH)
            ->assertSee('anonymous')
            ->click('#tick')
            ->assertSee('anonymous');
    }

    public function testAMountWithNoUserIsAnonymousAfterAVisitWithAUser(): void
    {
        $this->visit('/granted/me', user: self::ada())->assertSee('Hello Ada');

        $this->mount(self::USER_SWITCH)->assertSee('anonymous');
    }

    public function testTheTokenStorageHasTheTokenOfTheTestAfterTheEvents(): void
    {
        $this->mount(self::LIKES, ['scientist' => new Scientist(1, 'Ada')], user: self::ada())->click('#likes');

        self::assertNull(self::tokens()->getToken());
    }

    public function testAHandlerThatSignsInChangesTheUserOfThisComponentOnly(): void
    {
        $switch = $this->mount(self::USER_SWITCH)->assertSee('anonymous');
        $other = $this->mount(self::USER_SWITCH);

        $switch->click('#sign-in')->assertSee('Marie');
        $other->click('#tick')->assertSee('anonymous');
        $switch->click('#tick')->assertSee('Marie');
    }

    public function testAHandlerThatSignsOutSignsOutThisComponent(): void
    {
        $this->mount(self::USER_SWITCH, user: self::ada())
            ->assertSee('Ada')
            ->click('#sign-out')
            ->assertSee('anonymous');
    }

    public function testTheTokenOfTheUserHasTheirRoles(): void
    {
        $this->mount(self::USER_SWITCH, user: new InMemoryUser('Ada', 'ada', ['ROLE_EDITOR']))->click('#edit');

        $this->expectException(AccessDeniedException::class);
        $this->mount(self::USER_SWITCH, user: self::ada())->click('#edit');
    }

    public function testEachEventGetsTheUserOfTheUserProvider(): void
    {
        $this->mount(self::USER_SWITCH, user: new InMemoryUser('Ada', null))
            ->assertSee('Ada')
            ->assertSee('given')
            ->click('#tick')
            ->assertSee('Ada')
            ->assertSee('provider');
    }

    public function testAUserThatNoProviderKnowsStaysForTheEvents(): void
    {
        $this->mount(self::USER_SWITCH, user: new InMemoryUser('Grace', null))
            ->click('#tick')
            ->assertSee('Grace')
            ->assertSee('given');
    }

    public function testEachEventGetsTheUserOfTheProviderOfTheFirewall(): void
    {
        $this->mount(self::USER_SWITCH, user: new InMemoryUser('Root', null), firewall: 'admin')
            ->click('#tick')
            ->assertSee('Root')
            ->assertSee('provider');

        // The provider of the `main` firewall knows Ada, the provider of `admin` does not.
        $this->mount(self::USER_SWITCH, user: new InMemoryUser('Ada', null), firewall: 'admin')
            ->click('#tick')
            ->assertSee('Ada')
            ->assertSee('given');
    }

    public function testAUserThatAHandlerSignsInIsLoadedWithTheProviderOfTheirFirewall(): void
    {
        // Mounted with the `main` firewall, whose provider does not know Root.
        $this->mount(self::USER_SWITCH)
            ->click('#sign-in-admin')
            ->click('#tick')
            ->assertSee('Root')
            ->assertSee('provider');
    }

    public function testMountWithAnUnknownFirewallFailsAtTheFirstEvent(): void
    {
        $switch = $this->mount(self::USER_SWITCH, user: self::ada(), firewall: 'admn');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The app has no firewall "admn"');

        $switch->click('#tick');
    }

    public function testVisitWithAUserSendsTheSessionOfTheUser(): void
    {
        $this->visit('/granted/scientists/Ada', user: self::ada())
            ->assertStatus(200)
            ->click('#scientist')
            ->assertSee('Ada: 1');

        $this->visit('/granted/scientists/Marie', user: self::ada())->assertStatus(403);

        $this->visit('/granted/me', user: new InMemoryUser('Marie', 'marie'))->assertSee('Hello Marie');
    }

    public function testAPageOfTheSameBrowserHasTheSameUser(): void
    {
        $this->visit('/granted/me', user: self::ada())
            ->assertSee('Hello Ada')
            ->visit('/granted/scientists/Ada')
            ->assertStatus(200)
            ->assertSee('Ada: 0');
    }

    public function testACookieOfTheTestWinsOverTheSessionOfTheUser(): void
    {
        $name = array_key_first($this->visit('/granted/me', user: self::ada())->cookies());
        self::assertIsString($name);

        $this->visit('/granted/me', cookies: [$name => 'another-session'], user: self::ada())->assertStatus(401);
    }

    public function testVisitSavesTheTokenForTheGivenFirewall(): void
    {
        // The `main` firewall does not read the token of another firewall context.
        $this->visit('/granted/me', user: self::ada(), firewall: 'admin')->assertStatus(401);
    }

    public function testVisitWithNoUserIsAnonymous(): void
    {
        $this->visit('/granted/me')->assertStatus(401);
    }

    private static function ada(): InMemoryUser
    {
        return new InMemoryUser('Ada', 'ada');
    }

    private static function tokens(): TokenStorageInterface
    {
        $tokens = self::getContainer()->get('security.token_storage');
        \assert($tokens instanceof TokenStorageInterface);

        return $tokens;
    }
}
