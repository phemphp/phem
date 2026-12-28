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
 * An event around a `<Suspense>` boundary that loaded: its content is slow, so it renders again
 * only when it gets something else (tests/Fixtures/app/src/Ui/Loads/LoadedContentPage.phem).
 *
 * With no `kernel.debug`: the dev-mode check renders the full page again (see SkippedRenderCheckTest).
 */
final class LoadedContentTest extends TestCase
{
    use FixtureApp;
    use LoadsPage;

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
        $this->open('/loaded-content');
    }

    public function testTheContentStaysAfterAClickAroundIt(): void
    {
        $this->loaded('plain');
        $answer = $this->click('click');

        self::assertSame(0, Renders::of('plain'));
        self::assertSame(0, Renders::of('years'));
        self::assertStringContainsString('Clicks in the boundary: 1', $answer['streams'], 'the markup of the page in the boundary');
        self::assertStringNotContainsString('The plain rows', $answer['streams']);
    }

    public function testOnlyTheContentWithNewPropsRendersAgain(): void
    {
        $this->loaded('plain');
        $answer = $this->click('next');

        self::assertSame(0, Renders::of('plain'));
        self::assertSame(1, Renders::of('years'));
        self::assertStringContainsString('The years rows of 2027', $answer['streams']);
    }

    public function testTheContentOfABoundaryInABoundaryStays(): void
    {
        $this->loaded('plain', 'nested');
        $this->update($this->click('click'));
        $this->update($this->click('click'));

        self::assertSame(0, Renders::of('nested'));
        self::assertStringContainsString('Clicks 2', $this->html);
    }

    public function testTheContentStaysInTheComponentsAroundTheBoundary(): void
    {
        $this->loaded('around');
        $this->click('click');

        self::assertSame(0, Renders::of('around'));
    }

    public function testTheContentStaysInTheComponentsOfTheBoundary(): void
    {
        $this->loaded('inside');
        $answer = $this->click('click');

        self::assertSame(0, Renders::of('inside'));
        self::assertStringContainsString('<em>1 clicks</em>', $answer['streams'], 'the panel gets new children');
    }

    public function testAComponentThatReadsNewDataInEachRenderReadsThemOneTime(): void
    {
        $this->loaded('news');
        $this->click('click');

        self::assertSame(1, Renders::of('News.mount'));
    }

    public function testAComponentWithNoBoundaryRendersOneTime(): void
    {
        $this->loaded('around');
        $this->click('click');

        self::assertSame(1, Renders::of('Elsewhere'));
        self::assertSame(0, Renders::of('Inside'), 'its boundary shows the fallback');
    }

    public function testTheContentStaysWhenAnotherLoadJoinsThePage(): void
    {
        $load = $this->load('inside');
        $this->update($this->click('click'));
        Renders::reset();
        $this->html .= $load['streams'];
        $answer = $this->send(['handler' => $load['handlers'], 'event' => ['type' => 'load'], 'load' => ['state' => $load['state'], 'signature' => $load['signature'], 'heard' => []]]);

        self::assertSame(0, Renders::of('inside'));
        self::assertStringContainsString('<em>1 clicks</em>', $answer['streams']);
    }

    /**
     * Loads the boundaries one by one, and counts the renders from now.
     */
    private function loaded(string ...$boundaries): void
    {
        foreach ($boundaries as $boundary) {
            $this->update($this->load($boundary));
            self::assertStringContainsString('The '.$boundary.' rows', $this->html);
        }

        Renders::reset();
    }
}
