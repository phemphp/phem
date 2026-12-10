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

use Phem\Routing\PageMatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Loader\ClosureLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Router;

final class PageMatcherTest extends TestCase
{
    public function testAUrlOfTheAppThatIsNotAPageLeavesThePages(): void
    {
        $request = Request::create('http://shop.example/items/3', 'POST');
        $router = self::router($request);
        $matcher = new PageMatcher($router);

        self::assertFalse($matcher->leavesPages('/items/7', $request), 'a page');
        self::assertFalse($matcher->leavesPages('http://shop.example/items/7', $request), 'a page');
        self::assertFalse($matcher->leavesPages('/export', $request), 'a page with GET only: the visit is a GET');
        self::assertTrue($matcher->leavesPages('/legacy?tab=2', $request), 'a controller');
        self::assertTrue($matcher->leavesPages('/nowhere', $request), 'no route');
        self::assertFalse($matcher->leavesPages('https://other.example/legacy', $request), 'another site');
        self::assertFalse($matcher->leavesPages('//other.example/legacy', $request), 'another site');
        self::assertFalse($matcher->leavesPages('http://shop.example:8080/legacy', $request), 'another port');
        self::assertSame('POST', $router->getContext()->getMethod(), 'the context of the event comes back');
    }

    public function testARelativeUrlStaysWithThePages(): void
    {
        $request = Request::create('http://shop.example/legacy', 'POST');
        $matcher = new PageMatcher(self::router($request));

        self::assertFalse($matcher->leavesPages('?tab=2', $request));
        self::assertFalse($matcher->leavesPages('items/7', $request));
        self::assertFalse($matcher->leavesPages('#top', $request));
    }

    public function testTheBasePathOfTheAppIsNotInThePathOfTheRoute(): void
    {
        $request = Request::create('http://shop.example/app/index.php/items/3', 'POST', server: ['SCRIPT_NAME' => '/app/index.php', 'SCRIPT_FILENAME' => '/var/www/app/index.php']);
        $matcher = new PageMatcher(self::router($request));

        self::assertTrue($matcher->leavesPages('/app/index.php/legacy', $request));
        self::assertFalse($matcher->leavesPages('/app/index.php/items/7', $request));
    }

    /**
     * A router with page routes (`/items/{id}`, `/export` for GET only) and a controller route
     * (`/legacy`, GET only), in the context of the request of the event.
     */
    private static function router(Request $request): Router
    {
        $routes = new RouteCollection();
        $routes->add('item', new Route('/items/{id}', ['_phem_page' => 'App\\ItemPage'], methods: ['GET', 'POST']));
        $routes->add('export', new Route('/export', ['_phem_page' => 'App\\ExportPage'], methods: ['GET']));
        $routes->add('legacy', new Route('/legacy', ['_controller' => 'App\\Legacy'], methods: ['GET']));

        return new Router(new ClosureLoader(), static fn (): RouteCollection => $routes, [], new RequestContext()->fromRequest($request));
    }
}
