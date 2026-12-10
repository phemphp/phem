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

/**
 * The `mount()` of a class component gets the arguments of a Symfony controller
 * (tests/Fixtures/app/src/Ui/Arguments/MountArgumentsPage.phem).
 */
final class MountArgumentsTest extends TestCase
{
    use FixtureApp;

    public function testMountGetsTheRequestServicesAndAutowiredValues(): void
    {
        $response = $this->request('GET', '/arguments/mount?q=x');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('<p id="mount-log">x /arguments/mount test</p>', (string) $response->getContent());
    }

    public function testTheMountOfAChildComponentGetsItsServices(): void
    {
        $response = $this->request('GET', '/arguments/mount');

        self::assertMatchesRegularExpression('#<span id="mount-method" data-url="/arguments/mount" data-phem-c="phem[0-9a-f]{12}">GET 0</span>#', (string) $response->getContent());
    }

    public function testAnInheritedMountGetsTheServicesOfThePageButNoRouteValue(): void
    {
        $response = $this->request('GET', '/arguments/inherited/ada');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertMatchesRegularExpression('#<p id="inherited-log" data-phem-c="phem[0-9a-f]{12}">ada: /arguments/mount no route value</p>#', (string) $response->getContent());
    }

    public function testMountDuringAnEventGetsTheEventRequest(): void
    {
        $response = $this->request('GET', '/arguments/mount?q=x');
        $html = (string) $response->getContent();
        self::assertSame(200, $response->getStatusCode(), $html);
        self::assertMatchesRegularExpression('#<span id="mount-method" data-url="/arguments/mount" data-phem-c="phem[0-9a-f]{12}">GET 0</span>#', $html, 'the request of the page');
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/data-phem-on-click="([^"]+)"/', $html, $h));

        $response = $this->event('/arguments/mount', [
            'state' => html_entity_decode($m[1]),
            'signature' => $m[2],
            'handler' => $h[1],
            'event' => ['type' => 'click'],
        ]);
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertMatchesRegularExpression('#<span id="mount-method" data-url="/arguments/mount" data-phem-c="phem[0-9a-f]{12}">POST 1</span>#', $data['streams'], 'the child mounts again with the event request');
        self::assertStringContainsString('<p id="mount-log">x /arguments/mount test</p>', $data['streams'], 'the page keeps the state of its first render: its mount() does not run again');
        self::assertStringContainsString('x /arguments/mount test', StateJson::apply(html_entity_decode($m[1]), $data['changes']));
    }
}
