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

namespace App\Tests\BaseUi;

use function Playwright\Testing\expect;

final class DisclosureTest extends BaseUiTestCase
{
    // Fires `beforematch` on the panel, and counts the height animations that its open starts.
    private const FOUND_ANIMATIONS = <<<'JS'
        panel => {
            panel.dispatchEvent(new Event('beforematch', { bubbles: true }));
            getComputedStyle(panel).height;

            return panel.getAnimations().filter((animation) => animation.transitionProperty === 'height').length;
        }
        JS;

    public function testAccordionOpensOneItemAtATime(): void
    {
        $page = $this->visitComponent('accordion');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $what = $hero->getByRole('button', ['name' => 'What is Phem?']);
        $start = $hero->getByRole('button', ['name' => 'How do I get started?']);
        $answer = $hero->locator('text=Phem is a library of UI server components');

        expect($answer)->toBeHidden();
        $what->click();
        expect($what)->toHaveAttribute('aria-expanded', 'true');
        expect($what)->toHaveAttribute('data-panel-open', '');
        expect($answer)->toBeVisible();

        // As in Base UI v1.9.0, the arrow keys do not move the focus: Tab goes to the next trigger.
        expect($hero->locator('h3[data-phem-accordion-target="header"]')->first())->toHaveAttribute('data-open', '');
        $page->keyboard()->press('ArrowDown');
        expect($what)->toBeFocused();
        $page->keyboard()->press('Tab');
        expect($start)->toBeFocused();
        $page->keyboard()->press('Enter');
        expect($start)->toHaveAttribute('aria-expanded', 'true');
        expect($what)->toHaveAttribute('aria-expanded', 'false');
        expect($answer)->toBeHidden();
    }

    public function testAccordionWithRovingFocusMovesWithTheArrowKeysHomeAndEnd(): void
    {
        $page = $this->visitComponent('accordion');
        $hero = $page->getByRole('region', ['name' => 'Demo']);
        $triggers = $hero->locator('[data-slot="accordion-trigger"]');

        // The demo of Base UI has no `rovingFocus`: the value turns it on.
        $hero->locator('[data-controller~="phem-accordion"]')->first()->evaluate('el => el.setAttribute("data-phem-accordion-roving-focus-value", "true")');

        $triggers->first()->focus();
        $page->keyboard()->press('ArrowDown');
        expect($triggers->nth(1))->toBeFocused();
        $page->keyboard()->press('End');
        expect($triggers->last())->toBeFocused();
        $page->keyboard()->press('Home');
        expect($triggers->first())->toBeFocused();
    }

    public function testAccordionOpensMultiplePanels(): void
    {
        $page = $this->visitComponent('accordion');
        $example = $page->getByRole('region', ['name' => 'Open multiple panels']);

        $example->getByRole('button', ['name' => 'What is Phem?'])->click();
        $example->getByRole('button', ['name' => 'How do I get started?'])->click();
        expect($example->locator('text=Phem is a library of UI server components'))->toBeVisible();
        expect($example->locator('text=Head to the “Quickstart” guide'))->toBeVisible();
    }

    public function testAccordionHidesTheClosedPanelsUntilFound(): void
    {
        $page = $this->visitComponent('accordion');
        $example = $page->getByRole('region', ['name' => 'Hidden until found']);
        $panel = $example->locator('text=restocking fee')->locator('xpath=ancestor::*[@data-phem-accordion-target="panel"]');

        expect($panel)->toHaveAttribute('hidden', 'until-found');

        // The search of the browser fires `beforematch` on the panel with the text, and opens it
        // with no height animation: the browser scrolls to the text.
        self::assertSame(0, $panel->evaluate(self::FOUND_ANIMATIONS));
        $trigger = $example->getByRole('button', ['name' => 'What is your return policy?']);
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        expect($example->locator('text=restocking fee'))->toBeVisible();

        // The closed panel stays in the layout (`content-visibility: hidden`), with the height 0
        // after the end of the close.
        $trigger->click();
        expect($panel)->toHaveAttribute('hidden', 'until-found');
        $this->waitForAnimations($panel);
        self::assertSame(0, $panel->evaluate('panel => Math.round(panel.getBoundingClientRect().height)'));
    }

    public function testCollapsible(): void
    {
        $page = $this->visitComponent('collapsible');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $trigger = $hero->getByRole('button', ['name' => 'Recovery keys']);
        expect($hero->getByText('alien-bean-pasta'))->toBeHidden();

        $trigger->click();
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        expect($hero->getByText('alien-bean-pasta'))->toBeVisible();

        $trigger->click();
        expect($trigger)->toHaveAttribute('aria-expanded', 'false');
        expect($hero->getByText('alien-bean-pasta'))->toBeHidden();
    }

    public function testCollapsibleOpensWithTheKeyboardAndMeasuresItsPanel(): void
    {
        $page = $this->visitComponent('collapsible');
        $hero = $page->getByRole('region', ['name' => 'Demo']);
        $trigger = $hero->getByRole('button', ['name' => 'Recovery keys']);
        $panel = $hero->locator('[data-slot="collapsible-panel"]');

        $trigger->focus();
        $page->keyboard()->press('Enter');
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        expect($panel)->toBeVisible();

        // The height variable of the animation is `auto` when the panel is open, as in Base UI.
        $panel->evaluate('el => Promise.all(el.getAnimations().map((animation) => animation.finished))');
        self::assertSame('auto', $panel->evaluate('el => el.style.getPropertyValue("--collapsible-panel-height")'));

        $page->keyboard()->press('Space');
        expect($trigger)->toHaveAttribute('aria-expanded', 'false');
        expect($panel)->toBeHidden();
    }

    public function testCollapsibleHidesItsPanelUntilFound(): void
    {
        $page = $this->visitComponent('collapsible');
        $example = $page->getByRole('region', ['name' => 'Hidden until found']);
        $panel = $example->locator('[data-phem-collapsible-target="panel"]');

        expect($panel)->toHaveAttribute('hidden', 'until-found');

        // The search of the browser fires `beforematch` on the panel with the text, and opens it
        // with no height animation: the browser scrolls to the text.
        self::assertSame(0, $panel->evaluate(self::FOUND_ANIMATIONS));
        $trigger = $example->getByRole('button', ['name' => 'Shipping details']);
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        expect($example->locator('text=Standard shipping takes'))->toBeVisible();

        // The closed panel stays in the layout (`content-visibility: hidden`), with the height 0
        // after the end of the close.
        $trigger->click();
        expect($panel)->toHaveAttribute('hidden', 'until-found');
        $this->waitForAnimations($panel);
        self::assertSame(0, $panel->evaluate('panel => Math.round(panel.getBoundingClientRect().height)'));
    }

    public function testTraceOpensTheDetailsOfAStep(): void
    {
        $page = $this->visitComponent('trace');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);

        // The icons are not in the name of the button, and a line with no details is not a button.
        $trigger = $region('Demo')->getByRole('button', ['name' => 'Searched for the invoice template 2 files', 'exact' => true]);
        expect($region('Demo')->getByRole('button'))->toHaveCount(1);
        expect($trigger)->toHaveAttribute('aria-expanded', 'false');

        $trigger->focus();
        $page->keyboard()->press('Enter');
        expect($trigger)->toHaveAttribute('aria-expanded', 'true');
        expect($region('Demo')->getByText('templates/invoice.html.twig', ['exact' => true]))->toBeVisible();

        // A step in a step opens alone, and the step around it grows with it.
        $nested = $region('Steps in a step');
        $nested->getByRole('button', ['name' => 'Thought about the dates'])->click();
        $details = $nested->locator('[data-slot="trace-collapsible-content"]');
        expect($details->last())->toBeVisible();
        $this->waitForAnimations($nested);
        expect($nested->getByRole('button', ['name' => 'Worked for 42 seconds']))->toHaveAttribute('aria-expanded', 'true');
        self::assertTrue($details->first()->evaluate('el => el.scrollHeight <= el.clientHeight'));

        // A line that is a link, and a line that opens a dialog and gets the focus back.
        expect($region('Sources')->getByRole('link', ['name' => 'The DateTimeZone class (opens in a new tab)']))->toHaveAttribute('target', '_blank');
        $line = $region('Dialog')->getByRole('button', ['name' => 'Edited Price.php']);
        $line->click();
        expect($page->getByRole('dialog', ['name' => 'Price.php']))->toBeVisible();
        $page->keyboard()->press('Escape');
        expect($page->getByRole('dialog', ['name' => 'Price.php']))->toBeHidden();
        expect($line)->toBeFocused();
    }

    public function testTraceCutsALongTitleAndNotItsDescription(): void
    {
        $page = $this->visitComponent('trace');
        $line = $page->getByRole('region', ['name' => 'Description', 'exact' => true])->locator('[data-slot="trace-line"]')->nth(1);
        $cut = 'el => el.scrollWidth > el.clientWidth';

        self::assertTrue($line->locator('[data-slot="trace-title"]')->evaluate($cut));
        self::assertTrue($line->evaluate('el => el.getBoundingClientRect().right >= el.lastElementChild.getBoundingClientRect().right'));
        self::assertTrue($line->evaluate('el => el.getBoundingClientRect().right <= el.parentElement.getBoundingClientRect().right'));
    }

    public function testTraceShowsTheDetailsOfAStepWhileItRuns(): void
    {
        $page = $this->visitComponent('trace');
        $live = $page->getByRole('region', ['name' => 'Live run']);

        // The states are short: the page records the steps that are open while they run.
        $live->evaluate(<<<'JS'
            (el) => {
                window.openSteps = []
                new MutationObserver(() => {
                    const title = el.querySelector('[data-status="running"][aria-expanded="true"] [data-slot="trace-title"]')?.textContent
                    if (title && !window.openSteps.includes(title)) window.openSteps.push(title)
                }).observe(el, { subtree: true, childList: true, characterData: true, attributes: true })
            }
            JS);
        $live->getByRole('button', ['name' => 'Create the report'])->click();

        expect($live->getByRole('status'))->toHaveText('Report ready', ['timeout' => 15_000]);
        self::assertSame(['Reading the orders', 'Checking the totals', 'Writing the report'], $page->evaluate('() => window.openSteps'));

        // The details closed at the end of each step.
        expect($live->locator('[data-slot="trace-collapsible-trigger"][data-status="done"][aria-expanded="false"]'))->toHaveCount(3);
    }

    /**
     * On the real server: the kernel client gets all the parts of the text at the same time.
     */
    public function testTraceStreamsTheReasoningInAnOpenStep(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $page = $this->track($context->newPage());
        $page->goto('http://localhost:8001/base-ui/trace');
        $this->waitForControllers($page);
        $demo = $page->getByRole('region', ['name' => 'Reasoning']);
        $steps = $demo->locator('[data-slot="trace-collapsible"]');
        expect($steps)->toBeHidden();

        // The page records the texts of the open step while they come.
        $demo->evaluate(<<<'JS'
            (el) => {
                window.partial = new Set()
                new MutationObserver(() => {
                    const text = el.querySelector('[aria-expanded="true"][data-status="running"] + [data-open] [aria-busy="true"]')?.textContent
                    if (text) window.partial.add(text)
                }).observe(el, { subtree: true, childList: true, characterData: true })
            }
            JS);

        foreach ([1, 2] as $count) {
            $steps->last()->evaluate('(el) => { el.isLast = true }');
            $demo->getByRole('button', ['name' => 'Think about the order'])->click();

            // The step is the same element after the last render, and it closed.
            $done = $demo->getByRole('button', ['name' => 'Thought about the order']);
            expect($done)->toHaveCount($count, ['timeout' => 15_000]);
            expect($done->last())->toHaveAttribute('aria-expanded', 'false');
            self::assertTrue($steps->nth($count - 1)->evaluate('(el) => el.isLast === true'));
            expect($steps->last())->toBeHidden();
            self::assertGreaterThan(2 * $count, $page->evaluate('() => window.partial.size'));
        }

        $done->last()->click();
        expect($demo->locator('[data-slot="trace-collapsible-content"]')->nth(1))->toHaveText('The order has three items, and one of them is not in stock. I can send the two others today, and the last one next week. Two packages cost more than one, so I must ask the customer first.');
    }

    public function testTabs(): void
    {
        $page = $this->visitComponent('tabs');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $overview = $hero->getByRole('tab', ['name' => 'Overview']);
        $projects = $hero->getByRole('tab', ['name' => 'Projects']);

        expect($overview)->toHaveAttribute('aria-selected', 'true');
        expect($hero->getByRole('tabpanel'))->toHaveText('Workspace stats and activity.');

        $projects->click();
        expect($projects)->toHaveAttribute('aria-selected', 'true');
        expect($projects)->toHaveAttribute('data-active', '');
        expect($overview)->toHaveAttribute('aria-selected', 'false');
        expect($hero->getByRole('tabpanel'))->toHaveText('Milestones and deadlines.');

        // The arrow keys move the focus, and Enter selects.
        $page->keyboard()->press('ArrowRight');
        expect($hero->getByRole('tab', ['name' => 'Account']))->toBeFocused();
        $page->keyboard()->press('Enter');
        expect($hero->getByRole('tabpanel'))->toHaveText('Profile and preferences.');
    }

    public function testTheTabsIndicatorHasThePlaceOfTheSelectedTab(): void
    {
        $page = $this->visitComponent('tabs');
        $hero = $page->getByRole('region', ['name' => 'Demo']);
        $indicator = $hero->locator('[data-slot="tabs-indicator"]');
        $place = 'el => [el.getBoundingClientRect().left - el.closest("[data-slot=tabs-list]").getBoundingClientRect().left + "px", el.getBoundingClientRect().width + "px"]';
        $variables = 'el => [getComputedStyle(el).getPropertyValue("--active-tab-left").trim(), getComputedStyle(el).getPropertyValue("--active-tab-width").trim()]';

        foreach (['Overview', 'Account'] as $name) {
            $tab = $hero->getByRole('tab', ['name' => $name]);
            $tab->click();

            expect($tab)->toHaveAttribute('aria-selected', 'true');
            self::assertSame($tab->evaluate($place), $indicator->evaluate($variables), $name);
        }
    }

    public function testTabsAnimateTheirPanels(): void
    {
        $page = $this->visitComponent('tabs');
        $example = $page->getByRole('region', ['name' => 'Animated panels']);

        $example->getByRole('tab', ['name' => 'Account'])->click();
        expect($example->getByRole('tabpanel'))->toHaveText('Profile and preferences.');
        expect($example->locator('[data-phem-tabs-target="panel"][data-activation-direction="right"]')->first())->toBeAttached();
    }

    public function testTabsHiddenUntilFound(): void
    {
        $page = $this->visitComponent('tabs');
        $example = $page->getByRole('region', ['name' => 'Hidden until found']);

        // The panels that are not selected stay searchable.
        $panel = $example->locator('[data-phem-tabs-target="panel"][data-value="projects"]');
        expect($panel)->toHaveAttribute('hidden', 'until-found');

        // The search of the browser finds "deadlines": the browser sends beforematch to the panel.
        $panel->dispatchEvent('beforematch');
        expect($example->getByRole('tab', ['name' => 'Projects']))->toHaveAttribute('aria-selected', 'true');
        expect($panel)->toBeVisible();
        expect($example->locator('[data-phem-tabs-target="panel"][data-value="overview"]'))->toHaveAttribute('hidden', 'until-found');
    }
}
