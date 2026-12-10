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

namespace App\Tests;

use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * The agent bridge (phem_agent.js) on the Phem\Ui components: an agent reads the page with
 * `snapshot()` and changes it with `act()`, and the server gets the changes as from a person.
 */
final class AgentTest extends E2eTestCase
{
    public function testTheSnapshotListsTheComponentsWithTheirNamesAndTheirActions(): void
    {
        $page = $this->visitAgent();

        $snapshot = $page->evaluate('() => createAgent().snapshot()');

        self::assertSame([
            ['select', 'Region', 'europe', ['setValue', 'clear', 'setOpen']],
            ['switch', 'Notifications', false, ['setChecked']],
            ['tabs', 'Settings', 'general', ['setValue']],
            ['button', 'Save', null, ['press']],
            ['button', 'Delete', null, ['press']],
            ['button', 'Ask the model', null, ['press']],
        ], array_map(static fn (array $entry): array => [$entry['component'], $entry['label'], $entry['value'] ?? $entry['checked'] ?? null, $entry['actions']], $snapshot));
        self::assertSame('Deletes the project', $snapshot[4]['confirm']);
        self::assertSame(['Europe', 'North America', 'Asia'], array_column($snapshot[0]['items'], 'label'));
    }

    public function testActChangesTheComponentsAndWaitsForTheServer(): void
    {
        $page = $this->visitAgent();

        $result = $page->evaluate(<<<'JS'
            async () => {
                const sources = []
                document.addEventListener('phem-select:change', (event) => sources.push(event.detail.source))
                document.addEventListener('phem-toggle:change', (event) => sources.push(event.detail.source))
                const result = await createAgent().act({ steps: [
                    { ref: 'Region', action: 'setValue', args: ['North America'] },
                    { ref: 'Notifications', action: 'setChecked', args: [true] },
                    { ref: 'Settings', action: 'setValue', args: ['Billing'] },
                    { ref: 'Save', action: 'press' },
                ] })

                return { ...result, sources, saved: document.getElementById('saved').textContent }
            }
            JS);

        self::assertTrue($result['ok'], json_encode($result, \JSON_THROW_ON_ERROR));
        self::assertSame(['agent', 'agent'], $result['sources']);
        // act() returns after the answer of the server: the morph already shows the saved state.
        self::assertSame('north-america on', $result['saved']);
        self::assertSame('north-america', $result['values']['Region']);

        expect($page->getByRole('combobox', ['name' => 'Region']))->toContainText('North America');
        expect($page->getByRole('switch', ['name' => 'Notifications']))->toHaveAttribute('aria-checked', 'true');
        expect($page->getByRole('tab', ['name' => 'Billing']))->toHaveAttribute('aria-selected', 'true');
        expect($page->getByRole('listbox'))->toBeHidden();

        // The field of the panel that the agent opened is in the next snapshot.
        $labels = $page->evaluate('() => createAgent().snapshot().map((entry) => entry.label)');
        self::assertContains('Card holder', $labels);
    }

    public function testAConfirmMarkNeedsAPerson(): void
    {
        $page = $this->visitAgent();

        $refused = $page->evaluate("() => createAgent().act({ steps: [{ ref: 'Delete', action: 'press' }] })");
        self::assertFalse($refused['ok']);
        self::assertStringContainsString('Needs a person: "Deletes the project"', $refused['error']);
        expect($page->locator('#deletes'))->toHaveText('0');

        $allowed = $page->evaluate("() => createAgent({ allow: (step) => step.confirm === 'Deletes the project' }).act({ steps: [{ ref: 'Delete', action: 'press' }] })");
        self::assertTrue($allowed['ok']);
        expect($page->locator('#deletes'))->toHaveText('1');
    }

    public function testAModelOnTheServerCallsThePageTools(): void
    {
        $page = $this->visitAgent();

        // The handler sends an act and a snapshot: the browser runs them, and sends the results to
        // the onCall handler, with the bound region.
        $page->getByRole('button', ['name' => 'Ask the model'])->click();

        expect($page->locator('#answer'))->toHaveText('done, asia, 6 components');
        expect($page->getByRole('combobox', ['name' => 'Region']))->toContainText('Asia');
    }

    public function testSubscribeReportsTheClickOfAPersonFromTheLoadOfThePage(): void
    {
        $page = $this->visitAgent();

        // A real click: the switch sends the input events of its bound input, events of a script.
        // The page subscribed before the lazy controller of the switch joined.
        $page->getByText('Notifications')->click();

        expect($page->getByRole('switch', ['name' => 'Notifications']))->toHaveAttribute('aria-checked', 'true');
        $page->waitForFunction('() => window.pageChanges.length > 0');
        self::assertSame(
            [['Notifications', ['checked' => true], 'mouse']],
            array_map(static fn (array $change): array => [$change['label'], $change['changed'], $change['source']], $page->evaluate('() => window.pageChanges')),
        );
    }

    private function visitAgent(): PageInterface
    {
        $page = $this->visit('/agent');
        self::assertResponseIsSuccessful();

        // The controllers are lazy: wait until the select, the switch and the tabs joined.
        $page->waitForFunction("() => window.createAgent && createAgent().snapshot().filter((entry) => ['select', 'switch', 'tabs'].includes(entry.component)).length === 3");

        return $page;
    }
}
