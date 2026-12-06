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

use Phem\State\StateJson;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PathPageTest extends TestCase
{
    use FixtureApp;

    public function testClassPageGetsTheRouteValue(): void
    {
        $response = $this->request('GET', '/items/3');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('>Item 3: 0</button>', (string) $response->getContent());
    }

    public function testRouteValueOrItsDefaultGoesToThePathProperty(): void
    {
        self::assertMatchesRegularExpression('#<p id="hello" data-phem-c="phem[0-9a-f]{12}">Hello Ada</p>#', (string) $this->request('GET', '/hello/Ada')->getContent());
        self::assertMatchesRegularExpression('#<p id="hello" data-phem-c="phem[0-9a-f]{12}">Hello World</p>#', (string) $this->request('GET', '/hello')->getContent());
    }

    public function testRouteValueThatDoesNotMatchItsTypeIsNotFound(): void
    {
        self::assertSame(404, $this->request('GET', '/items/abc')->getStatusCode());
    }

    public function testEventKeepsTheRouteValue(): void
    {
        [$state, $signature, $handler] = $this->page('/items/3');
        self::assertSame(['id' => '3'], json_decode($state, true)['_path']);

        $response = $this->click('/items/3', $state, $signature, $handler);
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Item 3: 1', $data['streams']);
        self::assertArrayNotHasKey('_path', $data['changes'], 'the route values did not change');
        self::assertSame(['id' => '3'], json_decode(StateJson::apply($state, $data['changes']), true)['_path']);
    }

    public function testForgedRouteValueIsRejected(): void
    {
        [$state, $signature, $handler] = $this->page('/items/3');
        $forged = str_replace('"_path":{"id":"3"}', '"_path":{"id":"4"}', $state);
        self::assertNotSame($state, $forged);

        self::assertSame(409, $this->click('/items/3', $forged, $signature, $handler)->getStatusCode());
    }

    public function testStateOfAnotherUrlOfThePageIsRejected(): void
    {
        [$state, $signature, $handler] = $this->page('/items/3');

        self::assertSame(409, $this->click('/items/4', $state, $signature, $handler)->getStatusCode(), 'the access rules of /items/4 do not cover /items/3');
    }

    public function testStateOfAUrlWithAnEqualRouteValueIsRejected(): void
    {
        [$state, $signature, $handler] = $this->page('/scientists/1');

        // `'01' == '1'` in PHP: an access rule that finds no entity for `01` must not let the state of `1` run.
        self::assertSame(409, $this->click('/scientists/01', $state, $signature, $handler)->getStatusCode());
    }

    public function testMappedRouteValueFindsTheEntity(): void
    {
        $html = (string) $this->request('GET', '/scientists/1')->getContent();
        self::assertStringContainsString('>Ada: 0</button>', $html);
        self::assertStringContainsString('<title data-phem-head="">Ada</title>', $html, 'the <Head> of the page reads the entity');

        $html = (string) $this->request('GET', '/scientists/by-name/Marie')->getContent();
        self::assertStringContainsString('>Marie: 0</button>', $html);
        self::assertStringContainsString('<title data-phem-head="">Marie</title>', $html);
    }

    public function testRouteValueOfAnEntityThatDoesNotExistIsNotFound(): void
    {
        self::assertSame(404, $this->request('GET', '/scientists/9')->getStatusCode());
    }

    public function testNullableEntityGetsNull(): void
    {
        self::assertMatchesRegularExpression('#<p id="maybe" data-phem-c="phem[0-9a-f]{12}">Marie</p>#', (string) $this->request('GET', '/maybe/2')->getContent());
        self::assertMatchesRegularExpression('#<p id="maybe" data-phem-c="phem[0-9a-f]{12}">Nobody</p>#', (string) $this->request('GET', '/maybe/9')->getContent());
    }

    public function testEventFindsTheEntityAgain(): void
    {
        [$state, $signature, $handler] = $this->page('/scientists/1');
        self::assertSame(['scientist' => ['id' => '1']], json_decode($state, true)['_path'], 'the criteria, not the entity');

        $response = $this->click('/scientists/1', $state, $signature, $handler);

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode((string) $response->getContent(), true);
        self::assertStringContainsString('Ada: 1', $data['streams']);
        self::assertSame(['streams', 'changes', 'signature', 'query', 'events'], array_keys($data), 'the document does not render again');
        self::assertMatchesRegularExpression('#<template data-phem-head="\d+"><title>Ada</title></template>#', $data['streams'], 'the <Head> of the page renders again');
    }

    public function testFunctionPageGetsTheRouteValueTheRequestAndTheServices(): void
    {
        $response = $this->request('GET', '/memos/3');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('<p id="memo">Memo 3 GET /memos/4</p>', (string) $response->getContent());
        self::assertSame(404, $this->request('GET', '/memos/abc')->getStatusCode(), 'a value that does not match the type of its parameter');
    }

    public function testFunctionPageRendersAgainInAnEventWithTheEventRequest(): void
    {
        [$state, $signature, $handler] = $this->page('/memos/3');
        self::assertSame(['id' => '3'], json_decode($state, true)['_path'], 'the route values are in the signed state');

        $response = $this->click('/memos/3', $state, $signature, $handler);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(409, $this->click('/memos/4', $state, $signature, $handler)->getStatusCode(), 'the state is for another URL');
    }

    public function testFunctionPageGetsTheEntityOfItsRouteValue(): void
    {
        self::assertMatchesRegularExpression('#<p id="card" data-phem-c="phem[0-9a-f]{12}">Ada</p>#', (string) $this->request('GET', '/scientist-cards/1')->getContent());
        self::assertSame(404, $this->request('GET', '/scientist-cards/9')->getStatusCode());
    }

    public function testClassPageGetsTheDefaultValueOfAnOptionalRouteValue(): void
    {
        self::assertStringContainsString('>Page 1: 0</button>', (string) $this->request('GET', '/pages')->getContent());
        self::assertStringContainsString('>Page 3: 0</button>', (string) $this->request('GET', '/pages/3')->getContent());

        [$state, $signature, $handler] = $this->page('/pages');
        $response = $this->click('/pages', $state, $signature, $handler);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('Page 1: 1', json_decode((string) $response->getContent(), true)['streams'], 'an event keeps the default');
    }

    public function testFunctionPageGetsTheDefaultValuesOfOptionalRouteValues(): void
    {
        self::assertMatchesRegularExpression('#<p id="shelf" data-phem-c="phem[0-9a-f]{12}">Nobody 10</p>#', (string) $this->request('GET', '/shelves')->getContent());
        self::assertMatchesRegularExpression('#<p id="shelf" data-phem-c="phem[0-9a-f]{12}">Ada 10</p>#', (string) $this->request('GET', '/shelves/1')->getContent());
        self::assertMatchesRegularExpression('#<p id="shelf" data-phem-c="phem[0-9a-f]{12}">Marie 5</p>#', (string) $this->request('GET', '/shelves/2/5')->getContent());
    }

    public function testRouteOfTheApplicationGivesAPageASecondUrl(): void
    {
        self::assertStringContainsString('>Page 2: 0</button>', (string) $this->request('GET', '/again')->getContent(), 'the default of the route');
        self::assertStringContainsString('>Page 4: 0</button>', (string) $this->request('GET', '/again/4')->getContent());

        [$state, $signature, $handler] = $this->page('/again/4');
        $response = $this->click('/again/4', $state, $signature, $handler);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('Page 4: 1', json_decode((string) $response->getContent(), true)['streams'], 'the event route of the route');
    }

    public function testPageWithNoPathHasItsRouteInTheRoutesOfTheApplication(): void
    {
        self::assertStringContainsString('<p id="routed">Marie</p>', (string) $this->request('GET', '/routed-in-config/2')->getContent());
        self::assertSame(404, $this->request('GET', '/routed-in-config/9')->getStatusCode());
        self::assertSame('/routed-in-config/1', $this->service('router', UrlGeneratorInterface::class)->generate('App\Ui\Path\RoutedInConfigPage', ['id' => 1]), 'the name of the page is an alias of its route');

        [$state, $signature, $handler] = $this->page('/routed-in-config/2');

        self::assertSame(200, $this->click('/routed-in-config/2', $state, $signature, $handler)->getStatusCode());
    }

    /** @return array{0: string, 1: string, 2: string} the state, its signature, and the click handler */
    private function page(string $uri): array
    {
        $html = (string) $this->request('GET', $uri)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/data-phem-on-click="([^"]+)"/', $html, $h));

        return [html_entity_decode($m[1]), $m[2], $h[1]];
    }

    private function click(string $uri, string $state, string $signature, string $handler): Response
    {
        return $this->event($uri, [
            'state' => $state,
            'signature' => $signature,
            'handler' => $handler,
            'event' => ['type' => 'click'],
        ]);
    }
}
