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

use Phem\Test\ComponentTester;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A component that rendered, and that its parent did not print: the page has no element for it, so
 * the answer that shows it has its full HTML, and no placeholder (see
 * Phem\State\TreeShape::withMissing() and tests/Fixtures/app/src/Ui/Unchanged/MissingPage.phem).
 * The tester fails for a placeholder of a component that the page does not have.
 */
final class MissingComponentsTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see it).
    private const PANELS = 'App\Ui\Unchanged\Panels';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @return iterable<string, array{\Closure(self): ComponentTester}>
     */
    public static function openers(): iterable
    {
        yield 'a component' => [static fn (self $test): ComponentTester => $test->mount(self::PANELS)];
        yield 'a page' => [static fn (self $test): ComponentTester => $test->visit('/unchanged/missing')];
    }

    /**
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatThePageDidNotHaveShowsWithAllTheComponentsInIt(\Closure $open): void
    {
        $open($this)
            ->assertSelectorNotExists('#content')
            ->click('#toggle')
            ->assertSelectorTextContains('#content #tally', 'Count 0')
            ->assertSelectorTextContains('#content #card-shown #card-deep', 'Deep')
            ->assertSelectorTextContains('#toggle #card-icon', 'Toggle');
    }

    /**
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatLeftThePageComesBackWithItsState(\Closure $open): void
    {
        $open($this)
            ->click('#toggle')
            ->click('#tally')
            ->assertSelectorTextContains('#tally', 'Count 1')
            ->click('#toggle')
            ->assertSelectorNotExists('#tally')
            ->click('#toggle')
            ->assertSelectorTextContains('#content #tally', 'Count 1')
            ->assertSelectorTextContains('#content #card-deep', 'Deep');
    }

    /**
     * The panel opens in the second round of the event (see Phem\Listener\ListenerRounds).
     *
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatAListenerShows(\Closure $open): void
    {
        $open($this)
            ->click('#open')
            ->assertSelectorTextContains('#content #tally', 'Count 0')
            ->assertSelectorTextContains('#content #card-deep', 'Deep');
    }

    /**
     * The first round of the event takes the components out of the page, and the second one shows
     * them again.
     *
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatTheHandlerHidAndAListenerShows(\Closure $open): void
    {
        $open($this)
            ->click('#toggle')
            ->click('#tally')
            ->click('#reopen')
            ->assertSelectorTextContains('#content #tally', 'Count 1')
            ->assertSelectorTextContains('#content #card-deep', 'Deep');
    }

    /**
     * As above, for a component that is not in the HTML of its parent.
     *
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentInAPropThatTheHandlerHidAndAListenerShows(\Closure $open): void
    {
        $open($this)
            ->click('#shell-tally')
            ->click('#shell-reopen')
            ->assertSelectorTextContains('#shell #shell-tally', 'Count 1')
            ->click('#shell-tally')
            ->assertSelectorTextContains('#shell #shell-tally', 'Count 2');
    }

    /**
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testANewComponentThatAListenerShows(\Closure $open): void
    {
        $open($this)
            ->click('#add')
            ->assertSelectorNotExists('#item-0')
            ->click('#add-and-open')
            ->assertSelectorTextContains('#content #item-0', 'Count 0')
            ->assertSelectorTextContains('#content #item-1', 'Count 0');
    }

    /**
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatChangesOutOfThePageShowsItsNewState(\Closure $open): void
    {
        $open($this)
            ->click('#toggle')
            ->click('#toggle-and-count')
            ->assertSelectorTextContains('output', '1')
            ->assertSelectorNotExists('#tally')
            ->click('#toggle')
            ->assertSelectorTextContains('#content #tally', 'Count 1');
    }

    /**
     * The first round of the event shows the component, and the second one changes it.
     *
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatShowsAndThenHearsAnEventHasItsNewState(\Closure $open): void
    {
        $open($this)
            ->click('#toggle-and-count')
            ->assertSelectorTextContains('output', '1')
            ->assertSelectorTextContains('#content #tally', 'Count 1');
    }

    /**
     * The HTML of the parent does not have the component, but the page does: its updates go to the
     * browser.
     *
     * @param \Closure(self): ComponentTester $open
     */
    #[DataProvider('openers')]
    public function testAComponentThatAnotherComponentPrintsStillUpdates(\Closure $open): void
    {
        $open($this)
            ->click('#refresh')
            ->assertSelectorTextContains('#refresh', 'Refreshed 1')
            ->click('#shell-tally')
            ->assertSelectorTextContains('#shell #shell-tally', 'Count 1')
            ->click('#refresh')
            ->click('#shell-tally')
            ->assertSelectorTextContains('#shell #shell-tally', 'Count 2');
    }
}
