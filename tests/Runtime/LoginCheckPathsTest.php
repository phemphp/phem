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

namespace Phem\Tests\Runtime;

use Phem\Routing\LoginCheckPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class LoginCheckPathsTest extends TestCase
{
    private const PAGE = 'App\Ui\Auth\LoginPage';

    /**
     * @return iterable<string, array{string, string, bool, string}>
     */
    public static function wrongCheckPaths(): iterable
    {
        yield 'the path of a page' => ['form_login', '/login', false, 'The "check_path" "/login" of the form_login of the firewall "main" is the path of the page "App\Ui\Auth\LoginPage". The firewall takes the events of the page, because each event is a JSON POST to its path. Give "check_path" a route of its own, such as "login_check", or set "form_only: true".'];
        yield 'the path of a page with a value' => ['form_login', '/docs/intro', false, 'is the path of the page "App\Ui\DocPage"'];
        yield 'the path of a page for a json_login' => ['json_login', '/login', false, 'Give "check_path" a route of its own, such as "login_check".'];
        yield 'the path of a page for a json_login, with form_only' => ['json_login', '/login', true, 'of the json_login of the firewall "main" is the path of the page'];
        yield 'the path of a page that matches each path' => ['form_login', '/signin', false, 'is the path of the page "App\Ui\SlugPage"'];
        yield 'the route of a page' => ['form_login', 'app_ui_auth_loginpage', false, 'The "check_path" "app_ui_auth_loginpage" of the form_login of the firewall "main" is the route of the page "App\Ui\Auth\LoginPage".'];
        yield 'the page class' => ['form_login', self::PAGE, false, 'is the route of the page "App\Ui\Auth\LoginPage"'];
        yield 'the event route of a page' => ['json_login', 'phem_event.app_ui_auth_loginpage', false, 'is the route of the page'];
    }

    #[DataProvider('wrongCheckPaths')]
    public function testACheckPathThatIsAPageRouteFails(string $login, string $checkPath, bool $formOnly, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        self::logins($login, $checkPath, $formOnly)->check(self::routes());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function rightCheckPaths(): iterable
    {
        yield 'a route of its own' => ['form_login', 'login_check', false];
        yield 'a path of its own, before a page that matches each path' => ['form_login', '/login_check', false];
        yield 'the path of a page, with form_only' => ['form_login', '/login', true];
        yield 'the page class, with form_only' => ['form_login', self::PAGE, true];
        yield 'a path that no route matches' => ['json_login', '/api/login', false];
        yield 'an unknown route' => ['form_login', 'unknown', false];
    }

    #[DataProvider('rightCheckPaths')]
    public function testACheckPathOfItsOwnPasses(string $login, string $checkPath, bool $formOnly): void
    {
        $this->expectNotToPerformAssertions();

        self::logins($login, $checkPath, $formOnly)->check(self::routes());
    }

    private static function logins(string $login, string $checkPath, bool $formOnly): LoginCheckPaths
    {
        return new LoginCheckPaths([['firewall' => 'main', 'login' => $login, 'check_path' => $checkPath, 'form_only' => $formOnly]]);
    }

    /**
     * The routes as PageRoutes completes them: an event route before each page route.
     */
    private static function routes(): RouteCollection
    {
        $routes = new RouteCollection();
        foreach (['app_ui_auth_loginpage' => ['/login', self::PAGE], 'app_ui_docpage' => ['/docs/{slug}', 'App\Ui\DocPage']] as $name => [$path, $page]) {
            $routes->add('phem_event.'.$name, new Route($path, ['_controller' => 'phem.controller.event', '_phem_page' => $page], methods: ['POST']));
            $routes->add($name, new Route($path, ['_controller' => 'phem.controller.page', '_phem_page' => $page]));
        }

        $routes->addAlias(self::PAGE, 'app_ui_auth_loginpage');
        $routes->add('login_check', new Route('/login_check'));

        // A page that matches each path, after the route of the check path.
        $routes->add('phem_event.app_ui_slugpage', new Route('/{slug}', ['_controller' => 'phem.controller.event', '_phem_page' => 'App\Ui\SlugPage'], methods: ['POST']));
        $routes->add('app_ui_slugpage', new Route('/{slug}', ['_controller' => 'phem.controller.page', '_phem_page' => 'App\Ui\SlugPage']));

        return $routes;
    }
}
