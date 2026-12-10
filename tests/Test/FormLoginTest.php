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
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Security\Http\HttpUtils;

/**
 * A Symfony `form_login` with a page of the app as its login page: submit() sends the plain form
 * of the page to the check path, as the browser does (env `form_login`, see Ui/Login).
 */
final class FormLoginTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'form_login']);
    }

    public function testAPlainLoginFormSignsTheUserIn(): void
    {
        $login = $this->visit('/login')
            ->submit('form', ['_username' => 'ada', '_password' => 'ada'])
            ->assertRedirect('http://localhost/login/account');

        self::assertArrayHasKey('MOCKSESSID', $login->cookies());

        $login->followRedirect()
            ->assertStatus(200)
            ->assertSelectorTextContains('#account', 'Hello ada');
    }

    public function testAWrongPasswordShowsTheErrorOfTheFirewall(): void
    {
        $this->visit('/login')
            ->submit('form', ['_username' => 'ada', '_password' => 'wrong'])
            ->assertRedirect('http://localhost/login')
            ->followRedirect()
            ->assertSelectorTextContains('[role=alert]', 'Invalid credentials.')
            ->assertSelectorExists('input[name=_username][value=ada]');
    }

    public function testAMissingCsrfTokenFails(): void
    {
        $page = $this->visit('/login');
        $page->document()->querySelector('input[name=_csrf_token]')?->remove();

        $page->submit('form', ['_username' => 'ada', '_password' => 'ada'])
            ->assertRedirect('http://localhost/login')
            ->followRedirect()
            ->assertSelectorTextContains('[role=alert]', 'Invalid CSRF token.');
    }

    public function testTheTargetPathOfTheFirewallWins(): void
    {
        // The route alias of the page class works as the `login_path` of the firewall.
        $this->visit('/login/account')
            ->assertRedirect('http://localhost/login')
            ->followRedirect()
            ->submit('form', ['_username' => 'ada', '_password' => 'ada'])
            ->assertRedirect('http://localhost/login/account')
            ->followRedirect()
            ->assertSelectorTextContains('#account', 'Hello ada');
    }

    public function testTheEventsOfTheLoginPageStillWork(): void
    {
        $this->visit('/login')
            ->click('#clicks')
            ->assertState('clicks', 1)
            ->assertSee('Clicked 1');
    }

    public function testThePageAsTheCheckPathTakesTheEventsOfThePage(): void
    {
        $utils = self::getContainer()->get('security.http_utils');
        $router = self::getContainer()->get('router');
        \assert($utils instanceof HttpUtils && $router instanceof RequestMatcherInterface);

        // `check_path` matches the URL that a route name generates, so the alias of the page class
        // matches each POST to the page: its events too. The check path needs its own route.
        $request = Request::create('/login', 'POST', server: ['HTTP_X_PHEM_EVENT' => '1']);
        $request->attributes->add($router->matchRequest($request));
        self::assertTrue($utils->checkRequestPath($request, 'App\Ui\Login\LoginPage'));
        self::assertFalse($utils->checkRequestPath($request, 'login_check'));

        $request = Request::create('/login_check', 'POST');
        $request->attributes->add($router->matchRequest($request));
        self::assertTrue($utils->checkRequestPath($request, 'login_check'));
    }
}
