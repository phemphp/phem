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

use Phem\Tests\Fixtures\Renders;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;

/**
 * The first pass of an event ends when it finds the handler (see Phem\Rendering\HandlerSearch).
 *
 * With no `kernel.debug`: the dev-mode check renders the full page again (see SkippedRenderCheckTest).
 */
final class HandlerSearchTest extends TestCase
{
    use FixtureApp;

    private string $html = '';

    public function fixtureKernel(): TestKernel
    {
        if (null === $this->kernel) {
            $this->kernel = new TestKernel('nodebug', false);
            $this->kernel->boot();
        }

        return $this->kernel;
    }

    protected function setUp(): void
    {
        Renders::reset();
        $this->html = (string) $this->request('GET', '/skip/find')->getContent();
        self::assertSame(20, Renders::of('flat'));
        self::assertSame(20, Renders::of('rows'));
        Renders::$counts = [];
    }

    public function testTheRowsAfterTheHandlerRenderOneTime(): void
    {
        $streams = $this->click('flat-5');

        self::assertSame(5 + 20, Renders::of('flat'), 'the first pass ends at the row 5, the second pass renders all the rows');
        self::assertStringContainsString('Starred 5<', $streams);
        self::assertSame(19, substr_count($streams, '>Star '));
        self::assertSame(1, substr_count($streams, '<turbo-stream'));
    }

    public function testTheParentOfTheHandlerEndsAtItsRow(): void
    {
        $streams = $this->click('row-5');

        self::assertSame(5, Renders::of('rows'), 'the page does not render in the second pass');
        self::assertSame(0, Renders::of('flat'), 'a component before the row is kept');
        self::assertStringContainsString('Starred 5<', $streams);
        self::assertStringNotContainsString('Failed', $streams, 'the end of the pass is not an error of the <ErrorBoundary>');
        self::assertSame(1, substr_count($streams, '<li'));
    }

    public function testTheLastHandlerOfAListStillRuns(): void
    {
        self::assertStringContainsString('Starred 20<', $this->click('row-20'));
        self::assertSame(20, Renders::of('rows'));
    }

    public function testAHandlerThatChangesItsParentKeepsTheOtherRows(): void
    {
        $streams = $this->click('pick-5');

        self::assertStringContainsString('Picked 5', $streams);
        self::assertSame(2, Renders::of('PickRow'), 'the pass knows what the rows after the handler got: only the row of the handler renders, in the two passes');
        self::assertStringNotContainsString('>Pick 6<', $streams);
    }

    public function testTheChildrenAfterTheHandlerAreKept(): void
    {
        $streams = $this->click('parent');

        self::assertStringContainsString('Clicks 1<', $streams);
        self::assertSame(1, Renders::of('Probe'), 'only the probe with the new prop');
        self::assertSame(0, Renders::of('rows'), 'the pass ends after the component of the handler');
    }

    /**
     * Clicks a button of the page.
     *
     * @return string the streams of the answer
     */
    private function click(string $id): string
    {
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->html, $m));
        self::assertSame(1, preg_match('/<button id="'.$id.'"[^>]*data-phem-on-click="([^"]+)"/', $this->html, $h), $id);

        $response = $this->event('/skip/find', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $h[1], 'event' => ['type' => 'click']]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)['streams'];
    }
}
