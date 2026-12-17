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

use Phem\Test\Internal\StreamedContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An HTTP exception from the mount() of a child component (app/src/Ui/ChildErrors): Twig wraps it
 * in the template of the parent, and the response has its status (see Phem\Rendering\Renderer).
 */
final class ChildHttpExceptionTest extends TestCase
{
    use FixtureApp;

    /** @return iterable<string, array{int}> */
    public static function statuses(): iterable
    {
        yield 'not found' => [404];
        yield 'access denied' => [403];
    }

    #[DataProvider('statuses')]
    public function testThePageHasTheStatusOfTheChild(int $status): void
    {
        $response = $this->request('GET', '/child-errors/'.$status);

        self::assertSame($status, $response->getStatusCode(), 'not 500: the exception of Twig wraps it');
        self::assertStringContainsString('No item.', (string) $response->getContent());
    }

    #[DataProvider('statuses')]
    public function testAnEventHasTheStatusOfTheChild(int $status): void
    {
        [$html, $page] = $this->open($status);
        self::assertSame(1, preg_match('/data-phem-on-click="([^"]+)"/', $html, $h));

        $response = $this->event('/child-errors/later/'.$status, ['handler' => $h[1], 'event' => ['type' => 'click']] + $page);

        self::assertSame($status, $response->getStatusCode(), 'the child mounts in the second pass of the event');
    }

    #[DataProvider('statuses')]
    public function testAnEventWithNoHandlerLoadsThePageAgain(int $status): void
    {
        [$html, $page] = $this->open($status);
        self::assertSame(1, preg_match('/<input[^>]*name="opened"[^>]*data-phem-bind="([^"]+)"/', $html, $b));

        $response = $this->event('/child-errors/later/'.$status, ['handler' => null, 'event' => ['type' => 'input', 'live' => true], 'bound' => [html_entity_decode($b[1]) => true]] + $page);

        self::assertSame(409, $response->getStatusCode(), 'as a refresh of a page that this user cannot see now');
        self::assertSame('{"reload":true}', $response->getContent());
    }

    #[DataProvider('statuses')]
    public function testABoundaryKeepsTheStatusOfThePage(int $status): void
    {
        [$html, $page] = $this->open($status, '/child-errors/boundary/');
        self::assertStringContainsString('No item here.', $html, 'the fallback of the <ErrorBoundary>');
        self::assertStringContainsString('Loading the item…', $html, 'the <Suspense> streams after the response started');
        self::assertSame(1, preg_match('/data-phem-load="([^"]+)"/', $html, $l));

        $response = $this->event('/child-errors/boundary/'.$status, ['handler' => [$l[1]], 'event' => ['type' => 'load', 'value' => null, 'checked' => null, 'key' => null, 'form' => null]] + $page);

        self::assertSame($status, $response->getStatusCode(), 'the load event of the boundary');
    }

    /** @return array{0: string, 1: array{state: string, signature: string}} the HTML of the page, and its state */
    private function open(int $status, string $path = '/child-errors/later/'): array
    {
        $response = $this->request('GET', $path.$status);
        $html = StreamedContent::of($response);
        self::assertSame(200, $response->getStatusCode(), $html);
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));

        return [$html, ['state' => html_entity_decode($m[1]), 'signature' => $m[2]]];
    }
}
