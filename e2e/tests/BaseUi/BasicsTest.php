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

/** The components with no controller: the markup and the ARIA of the server render. */
final class BasicsTest extends BaseUiTestCase
{
    public function testButton(): void
    {
        $page = $this->visitComponent('button');

        $button = $page->getByRole('region', ['name' => 'Demo'])->getByRole('button', ['name' => 'Submit']);
        expect($button)->toHaveAttribute('type', 'button');
        $button->focus();
        expect($button)->toBeFocused();
    }

    public function testBreadcrumbShowsThePathToTheCurrentPage(): void
    {
        $page = $this->visitComponent('breadcrumb');
        $nav = $page->getByRole('navigation', ['name' => 'Basic breadcrumb']);

        // The separators are not items for a screen reader.
        expect($nav->getByRole('listitem'))->toHaveCount(3);
        expect($nav->getByRole('link', ['name' => 'Home']))->toHaveAttribute('href', '#');

        // The current page is not a link of the page: no keyboard focus.
        $current = $nav->getByRole('link', ['name' => 'Breadcrumb', 'exact' => true]);
        expect($current)->toHaveAttribute('aria-current', 'page');
        expect($current)->toHaveAttribute('aria-disabled', 'true');
        self::assertSame('SPAN', $current->evaluate('el => el.tagName'));

        $caret = $nav->locator('[data-slot="breadcrumb-separator"] svg')->first();
        self::assertSame(14, $caret->evaluate('el => el.getBoundingClientRect().width'));
        self::assertSame('none', $caret->evaluate('el => getComputedStyle(el).rotate'));
    }

    public function testBreadcrumbCaretPointsToTheLeftInARightToLeftText(): void
    {
        $page = $this->visitComponent('breadcrumb');
        $nav = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->getByRole('navigation');

        expect($nav)->toHaveAttribute('dir', 'rtl');
        self::assertSame('180deg', $nav->locator('[data-slot="breadcrumb-separator"] svg')->first()->evaluate('el => getComputedStyle(el).rotate'));

        // The first item is on the right.
        $first = $nav->getByRole('listitem')->first()->evaluate('el => el.getBoundingClientRect().left');
        $last = $nav->getByRole('listitem')->last()->evaluate('el => el.getBoundingClientRect().left');
        self::assertGreaterThan($last, $first);
    }

    public function testButtonRenderedAsAnotherTag(): void
    {
        $page = $this->visitComponent('button');

        $button = $page->getByRole('button', ['name' => 'Button that can contain complex children']);
        self::assertSame('DIV', $button->evaluate('el => el.tagName'));
        expect($button)->toHaveAttribute('tabindex', '0');
        $button->focus();
        expect($button)->toBeFocused();
    }

    public function testButtonKeepsTheFocusInItsLoadingState(): void
    {
        $page = $this->visitComponent('button');
        $example = $page->getByRole('region', ['name' => 'Loading states']);

        $button = $example->getByRole('button');
        expect($button)->toHaveAttribute('aria-labelledby', 'loading-label');
        expect($example->getByRole('button', ['name' => 'Submit', 'exact' => true]))->toBeVisible();
        $button->focus();

        // `phem:lock` disables the button at the click, before the server answers: read it in the
        // same task as the click. A second click sends no event.
        $state = $button->evaluate(<<<'JS'
            (el) => {
                let events = 0
                document.addEventListener('phem:queue', () => events++)
                el.click()
                el.click()

                return [el.getAttribute('aria-disabled'), document.getElementById('loading-label').innerText.trim(), events]
            }
            JS);
        self::assertSame(['true', 'Submitting', 1], $state);
        expect($button)->toBeFocused();

        // The answer comes after 4 seconds: the button is enabled again.
        expect($example->getByRole('button', ['name' => 'Submit', 'exact' => true]))->withTimeout(10_000)->toBeVisible();
        expect($button)->not()->toHaveAttribute('aria-disabled', 'true');
        expect($button)->toBeFocused();
    }

    public function testButtonGroup(): void
    {
        $page = $this->visitComponent('button-group');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $style = <<<'JS'
            el => {
                const css = getComputedStyle(el)

                return ['borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'borderTopLeftRadius', 'borderTopRightRadius', 'borderBottomRightRadius', 'borderBottomLeftRadius'].map(name => parseFloat(css[name]))
            }
            JS;
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        // The theme of the examples has no radius: a radius shows which corners the group keeps.
        $page->evaluate("() => document.documentElement.style.setProperty('--radius', '10px')");

        // Only the first control keeps its start border, and only the ends of the group are round.
        // The trigger of the menu is the last control.
        $group = $region('Demo')->getByRole('group', ['name' => 'Message actions']);
        $archive = $group->getByRole('button', ['name' => 'Archive']);
        $report = $group->getByRole('button', ['name' => 'Report']);
        $more = $group->getByRole('button', ['name' => 'More actions']);
        self::assertEquals([1, 1, 1, 1, 8, 0, 0, 8], $archive->evaluate($style));
        self::assertEquals([1, 1, 1, 0, 0, 0, 0, 0], $report->evaluate($style));
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $more->evaluate($style));
        self::assertEqualsWithDelta($archive->evaluate($box)['right'], $report->evaluate($box)['left'], 0.1);
        self::assertEqualsWithDelta($report->evaluate($box)['right'], $more->evaluate($box)['left'], 0.1);

        // Each button is a tab stop, and the focused one is over the next one.
        $archive->focus();
        $page->keyboard()->press('Tab');
        expect($report)->toBeFocused();
        expect($report)->toHaveCSS('z-index', '1');
        $page->keyboard()->press('Tab');
        expect($more)->toBeFocused();
        expect($more)->toHaveCSS('z-index', '1');
        expect($report)->toHaveCSS('z-index', 'auto');

        // An open menu changes nothing in the group.
        $more->click();
        expect($page->getByRole('menuitem', ['name' => 'Snooze']))->toBeVisible();
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $more->evaluate($style));
        $page->keyboard()->press('Escape');
        expect($page->getByRole('menuitem', ['name' => 'Snooze']))->toBeHidden();

        $zoom = $region('Orientation')->getByRole('button');
        self::assertEquals([1, 1, 1, 1, 8, 8, 0, 0], $zoom->nth(0)->evaluate($style));
        self::assertEquals([0, 1, 1, 1, 0, 0, 8, 8], $zoom->nth(1)->evaluate($style));
        self::assertEqualsWithDelta($zoom->nth(0)->evaluate($box)['bottom'], $zoom->nth(1)->evaluate($box)['top'], 0.1);

        // Groups in a group have a space between them, and each one has its own ends.
        $pages = $region('Groups in a group');
        $third = $pages->getByRole('button', ['name' => '3']);
        $previous = $pages->getByRole('button', ['name' => 'Previous page']);
        self::assertEqualsWithDelta(8, $previous->evaluate($box)['left'] - $third->evaluate($box)['right'], 0.1);
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $third->evaluate($style));
        self::assertEquals([1, 1, 1, 1, 8, 0, 0, 8], $previous->evaluate($style));

        // The separator is over the end border of the first button, between its top and its bottom.
        $clipboard = $region('Separator');
        $copy = $clipboard->getByRole('button', ['name' => 'Copy'])->evaluate($box);
        $line = $clipboard->getByRole('separator')->evaluate($box);
        self::assertEqualsWithDelta(1, $line['width'], 0.1);
        self::assertEqualsWithDelta($copy['right'], $line['right'], 0.1);
        self::assertEqualsWithDelta($copy['height'] - 2, $line['height'], 0.1);

        // The input takes the width that the button does not use.
        $search = $region('With an input');
        $input = $search->getByRole('searchbox', ['name' => 'Order number']);
        self::assertEquals([1, 1, 1, 1, 8, 0, 0, 8], $input->evaluate($style));
        self::assertEqualsWithDelta($search->getByRole('group')->evaluate($box)['width'], $input->evaluate($box)['width'] + $search->getByRole('button')->evaluate($box)['width'], 0.1);

        // A click on the text that is a label goes to the input.
        $address = $region('With a text');
        $address->getByText('https://')->click();
        expect($address->getByRole('textbox', ['name' => 'https://']))->toBeFocused();
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $address->getByText('.example.com')->evaluate($style));

        // The trigger of the select is a control of the group, and its choice changes its text.
        $amount = $region('With a select');
        $currency = $amount->getByRole('combobox', ['name' => 'Currency']);
        self::assertEquals([1, 1, 1, 1, 8, 0, 0, 8], $currency->evaluate($style));
        self::assertEqualsWithDelta($currency->evaluate($box)['right'], $amount->getByRole('textbox', ['name' => 'Value'])->evaluate($box)['left'], 0.1);
        $currency->click();
        $page->getByRole('option', ['name' => 'Pound'])->click();
        expect($currency)->toContainText('Pound');

        // A component of the app around the menu changes nothing.
        $publish = $region('Split button');
        $other = $publish->getByRole('button', ['name' => 'Other ways to publish']);
        $other->evaluate("el => { const menu = el.closest('[data-slot=menu]'); const wrapper = document.createElement('phem-c'); menu.replaceWith(wrapper); wrapper.append(menu) }");
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $other->evaluate($style));

        $merge = $region('With a popover');
        self::assertEquals([1, 1, 1, 0, 0, 8, 8, 0], $merge->getByRole('button', ['name' => 'About the merge'])->evaluate($style));
        $merge->getByRole('button', ['name' => 'About the merge'])->click();
        expect($page->getByRole('dialog', ['name' => 'Ready to merge']))->toBeVisible();

        // In a right-to-left text, the first button is on the right.
        $rtl = $region('RTL')->getByRole('button');
        self::assertEquals([1, 1, 1, 1, 0, 8, 8, 0], $rtl->nth(0)->evaluate($style));
        self::assertEquals([1, 0, 1, 1, 8, 0, 0, 8], $rtl->nth(2)->evaluate($style));
    }

    public function testInput(): void
    {
        $page = $this->visitComponent('input');

        $input = $page->getByRole('textbox', ['name' => 'Name']);
        $input->fill('Colm');
        expect($input)->toHaveValue('Colm');
    }

    public function testInputGroup(): void
    {
        $page = $this->visitComponent('input-group');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $corners = <<<'JS'
            el => {
                const css = getComputedStyle(el)

                return ['borderLeftWidth', 'borderTopLeftRadius', 'borderTopRightRadius', 'borderBottomRightRadius', 'borderBottomLeftRadius'].map(name => parseFloat(css[name]))
            }
            JS;
        // The theme of the examples has no radius: a radius shows which corners a group keeps.
        $page->evaluate("() => document.documentElement.style.setProperty('--radius', '10px')");

        // The group has the height of a control and the only border.
        $demo = $region('Demo');
        $group = $demo->getByRole('group');
        $search = $demo->getByRole('searchbox', ['name' => 'Search the orders']);
        self::assertEqualsWithDelta(32, $group->evaluate($box)['height'], 0.1);
        expect($search)->toHaveCSS('border-top-width', '0px');
        expect($group)->toHaveCSS('outline-style', 'none');

        // A click on the icon that is a label goes to the input, and the group shows the focus.
        $demo->locator('label')->click();
        expect($search)->toBeFocused();
        expect($group)->toHaveCSS('outline-style', 'solid');
        expect($group)->toHaveCSS('outline-width', '2px');
        expect($search)->toHaveCSS('outline-width', '0px');

        // The addons are at the start, at the end, above and below the input.
        $align = $region('Align');
        $input = $align->getByRole('textbox');
        $addon = $align->locator('[data-slot="input-group-addon"]');
        self::assertEqualsWithDelta($addon->nth(0)->evaluate($box)['right'], $input->nth(0)->evaluate($box)['left'], 0.1);
        self::assertEqualsWithDelta($input->nth(1)->evaluate($box)['right'], $addon->nth(1)->evaluate($box)['left'], 0.1);
        self::assertEqualsWithDelta($addon->nth(2)->evaluate($box)['bottom'], $input->nth(2)->evaluate($box)['top'], 0.1);
        self::assertEqualsWithDelta($input->nth(3)->evaluate($box)['bottom'], $addon->nth(3)->evaluate($box)['top'], 0.1);
        self::assertEqualsWithDelta(32, $input->nth(3)->evaluate($box)['height'], 0.1);
        self::assertEqualsWithDelta($input->nth(2)->evaluate($box)['width'], $addon->nth(2)->evaluate($box)['width'], 0.1);

        // The focus of a button is not the focus of the group.
        $buttons = $region('With a button');
        $copy = $buttons->getByRole('button', ['name' => 'Copy']);
        $buttons->getByRole('textbox', ['name' => 'Link'])->focus();
        $page->keyboard()->press('Tab');
        expect($copy)->toBeFocused();
        expect($copy)->toHaveCSS('outline-style', 'solid');
        expect($buttons->getByRole('group')->first())->toHaveCSS('outline-style', 'none');
        self::assertEqualsWithDelta(24, $copy->evaluate($box)['height'], 0.1);

        $menu = $region('With a menu');
        $menu->getByRole('button', ['name' => 'Search in'])->click();
        expect($page->getByRole('menuitem', ['name' => 'Customers']))->toBeVisible();
        self::assertEqualsWithDelta(32, $menu->getByRole('group')->first()->evaluate($box)['height'], 0.1);
        $page->keyboard()->press('Escape');
        expect($page->getByRole('menuitem', ['name' => 'Customers']))->toBeHidden();

        // The group grows with the textarea.
        $comment = $region('With a textarea');
        $textarea = $comment->getByRole('textbox', ['name' => 'Comment']);
        $before = $comment->getByRole('group')->evaluate($box)['height'];
        $textarea->fill("1\n2\n3\n4\n5\n6");
        self::assertGreaterThan($before, $comment->getByRole('group')->evaluate($box)['height']);
        expect($comment->getByText('11/280'))->toBeVisible();
        self::assertEqualsWithDelta($textarea->evaluate($box)['bottom'], $comment->locator('[data-slot="input-group-addon"]')->evaluate($box)['top'], 0.1);

        // The label of the field goes to the input, and the description describes it.
        $site = $region('In a field')->getByRole('textbox', ['name' => 'Address of the site']);
        $description = $region('In a field')->getByText('We check it once a day.')->getAttribute('id');
        self::assertNotNull($description);
        expect($site)->toHaveAttribute('aria-describedby', $description);

        // In a button group, the group shares its borders. The button in it keeps its corners.
        $address = $region('In a button group');
        $domain = $address->locator('[data-slot="input-group"]');
        $clear = $address->getByRole('button', ['name' => 'Clear the domain']);
        self::assertEquals([0, 0, 0, 0, 0], $domain->evaluate($corners));
        self::assertEquals([0, 8, 8, 8, 8], $clear->evaluate($corners));
        self::assertEqualsWithDelta($address->getByText('https://')->evaluate($box)['right'], $domain->evaluate($box)['left'], 0.1);
        $address->getByRole('textbox')->focus();
        expect($domain)->toHaveCSS('z-index', '1');

        // In a right-to-left text, the end is on the left.
        $rtl = $region('RTL');
        self::assertLessThan($rtl->getByRole('textbox')->evaluate($box)['left'], $rtl->locator('[data-slot="input-group-addon"]')->evaluate($box)['left']);
    }

    public function testAttachment(): void
    {
        $page = $this->visitComponent('attachment');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;

        // The media is next to the text, or above it with the full width.
        $images = $region('Image')->locator('[data-slot="attachment"]');
        $media = $region('Image')->locator('[data-slot="attachment-media"]');
        $text = $region('Image')->locator('[data-slot="attachment-content"]');
        self::assertEqualsWithDelta(40, $media->nth(0)->evaluate($box)['width'], 0.1);
        self::assertGreaterThan($media->nth(0)->evaluate($box)['right'], $text->nth(0)->evaluate($box)['left']);
        self::assertEqualsWithDelta($images->nth(1)->evaluate($box)['width'] - 18, $media->nth(1)->evaluate($box)['width'], 0.1);
        self::assertGreaterThan($media->nth(1)->evaluate($box)['bottom'], $text->nth(1)->evaluate($box)['top']);

        // Only the title of a file in progress has the light, and a progress is on its own line.
        $states = $region('States');
        foreach (['notes.md' => 'none', 'interview.mp4' => 'phem-shimmer', 'customers.csv' => 'phem-shimmer', 'backup.zip' => 'none', 'invoice.pdf' => 'none'] as $name => $animation) {
            expect($states->getByText($name, ['exact' => true]))->toHaveCSS('animation-name', $animation);
        }

        self::assertGreaterThanOrEqual(
            $states->locator('[data-slot="attachment-content"]')->nth(1)->evaluate($box)['bottom'],
            $states->getByRole('progressbar', ['name' => 'Upload of interview.mp4'])->evaluate($box)['top'],
        );

        // The group fades only at the side that has more attachments.
        $group = $region('Group')->getByRole('list', ['name' => 'Files of the message']);
        $fade = "(el, [start, end]) => { const css = getComputedStyle(el); return css.getPropertyValue('--phem-fade-start') === start && css.getPropertyValue('--phem-fade-end') === end }";
        expect($group->getByRole('listitem'))->toHaveCount(5);
        self::assertTrue($group->evaluate($fade, ['0px', '40px']));

        // A button that is out of the row scrolls into it with the focus.
        $last = $group->getByRole('button', ['name' => 'Remove slides.key']);
        $last->focus();
        $page->waitForFunction("() => { const el = document.querySelector('[aria-label=\"Files of the message\"]'); return el.scrollLeft > 0 && el.scrollLeft + el.clientWidth >= el.scrollWidth - 1 }");
        $page->waitForFunction("() => { const css = getComputedStyle(document.querySelector('[aria-label=\"Files of the message\"]')); return css.getPropertyValue('--phem-fade-start') === '40px' && parseFloat(css.getPropertyValue('--phem-fade-end')) < 1 }");
        self::assertLessThanOrEqual($group->evaluate($box)['right'], $last->evaluate($box)['right']);

        // The link is over the full attachment, and the action is above the link.
        $link = $region('Link');
        $open = $link->getByRole('link', ['name' => 'Open research-summary.pdf']);
        self::assertEquals($link->locator('[data-slot="attachment"]')->evaluate($box), $open->evaluate($box));
        $link->getByRole('button', ['name' => 'Remove research-summary.pdf'])->click();
        self::assertStringEndsNotWith('#research-summary', $page->url());
        $open->click();
        self::assertStringEndsWith('#research-summary', $page->url());

        // The trigger opens the dialog, and it has the focus again after the dialog closes.
        $preview = $region('Dialog')->getByRole('button', ['name' => 'Preview station.jpg']);
        $preview->click();
        $dialog = $page->getByRole('dialog', ['name' => 'station.jpg']);
        expect($dialog)->toBeVisible();
        $page->keyboard()->press('Escape');
        expect($dialog)->toBeHidden();
        expect($preview)->toBeFocused();

        // The attachments of the composer fit in its box.
        $composer = $region('In a composer');
        self::assertLessThan($composer->getByRole('textbox', ['name' => 'Message'])->evaluate($box)['top'], $composer->getByRole('list')->evaluate($box)['bottom'] - 1);

        // The form shows a file after its upload, and removes it.
        $upload = $region('Upload');
        $input = $upload->locator('input[type="file"]');
        $input->setInputFiles([__FILE__]);
        $upload->getByRole('button', ['name' => 'Attach'])->click();
        expect($upload->getByText('BasicsTest.php', ['exact' => true]))->toBeVisible();
        expect($upload->getByText('New files', ['exact' => true]))->toBeHidden();
        expect($input)->toHaveValue('');
        $upload->getByRole('button', ['name' => 'Remove BasicsTest.php'])->click();
        expect($upload->getByText('BasicsTest.php', ['exact' => true]))->toHaveCount(0);

        // In a right-to-left text, the media is on the right and the action on the left.
        $rtl = $region('RTL');
        $content = $rtl->locator('[data-slot="attachment-content"]')->evaluate($box);
        self::assertGreaterThan($content['right'], $rtl->locator('[data-slot="attachment-media"]')->evaluate($box)['left']);
        self::assertLessThan($content['left'], $rtl->getByRole('button')->evaluate($box)['right']);
    }

    public function testMarker(): void
    {
        $page = $this->visitComponent('marker');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $line = '(el, side) => { const css = getComputedStyle(el, side); return { width: parseFloat(css.width) || 0, height: parseFloat(css.height) || 0 } }';

        // Only the border variant has a line below it, and only the separator has a line on each side.
        $variants = $region('Variants')->locator('[data-slot="marker"]');
        expect($variants->nth(0))->toHaveCSS('border-bottom-width', '0px');
        expect($variants->nth(1))->toHaveCSS('border-bottom-width', '1px');
        expect($variants->nth(2))->toHaveCSS('border-bottom-width', '0px');
        self::assertEquals(0, $variants->nth(0)->evaluate($line, '::before')['width']);

        // The two lines of the separator have the same width, so its text is in the center.
        $before = $variants->nth(2)->evaluate($line, '::before');
        $after = $variants->nth(2)->evaluate($line, '::after');
        self::assertGreaterThan(50, $before['width']);
        self::assertEqualsWithDelta($before['width'], $after['width'], 0.1);
        self::assertEqualsWithDelta(1, $before['height'], 0.1);
        $separator = $variants->nth(2)->evaluate($box);
        $text = $variants->nth(2)->locator('[data-slot="marker-content"]')->evaluate($box);
        self::assertEqualsWithDelta(($separator['left'] + $separator['right']) / 2, ($text['left'] + $text['right']) / 2, 0.6);

        // The icon is before the text, or above it with flex-col.
        $icons = $region('Icon')->locator('[data-slot="marker-icon"]');
        $texts = $region('Icon')->locator('[data-slot="marker-content"]');
        self::assertEqualsWithDelta(16, $icons->nth(0)->locator('svg')->evaluate($box)['width'], 0.1);
        self::assertEqualsWithDelta(8, $texts->nth(0)->evaluate($box)['left'] - $icons->nth(0)->evaluate($box)['right'], 0.1);
        self::assertGreaterThanOrEqual($icons->nth(2)->evaluate($box)['bottom'], $texts->nth(2)->evaluate($box)['top']);

        // The spinner in the icon is not a second status.
        expect($region('Status')->getByRole('status'))->toHaveCount(3);

        // A link and a button have the name of their text, and a hover color.
        $links = $region('Link and button');
        $link = $links->getByRole('link', ['name' => 'View the pull request']);
        $button = $links->getByRole('button', ['name' => 'Show 12 older messages']);
        $muted = $variants->nth(0)->evaluate('el => getComputedStyle(el).color');
        expect($link)->toHaveCSS('text-decoration-line', 'underline');

        foreach ([$link, $button] as $control) {
            expect($control)->toHaveCSS('color', $muted);
            $control->hover();
            expect($control)->not()->toHaveCSS('color', $muted);
        }

        $link->focus();
        $page->keyboard()->press('Tab');
        expect($button)->toBeFocused();
        expect($button)->toHaveCSS('outline-style', 'solid');
        expect($links->getByRole('link', ['name' => 'Learn more']))->toHaveCSS('text-decoration-line', 'underline');

        // The marker is the name of the trigger, and the trigger opens the panel.
        $collapsible = $region('In a collapsible');
        $collapsible->getByRole('button', ['name' => 'Worked for 42 seconds'])->click();
        expect($collapsible->getByText('Read 4 files, changed 2 files and ran the tests.'))->toBeVisible();

        // In a right-to-left text, the icon is on the right of the text.
        $rtl = $region('RTL');
        self::assertGreaterThan($rtl->locator('[data-slot="marker-content"]')->first()->evaluate($box)['right'], $rtl->locator('[data-slot="marker-icon"]')->evaluate($box)['left']);
    }

    public function testMessage(): void
    {
        $page = $this->visitComponent('message');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $part = static fn (string $name, int $message, string $slot) => $region($name)->locator('[data-slot="message"]')->nth($message)->locator('[data-slot="'.$slot.'"]')->last()->evaluate($box);

        // The avatar is at the side of the message, and the bubble is next to it.
        $start = $part('Alignment', 0, 'bubble-content');
        $end = $part('Alignment', 1, 'bubble-content');
        self::assertEqualsWithDelta(8, $start['left'] - $part('Alignment', 0, 'message-avatar')['right'], 0.1);
        self::assertEqualsWithDelta(8, $part('Alignment', 1, 'message-avatar')['left'] - $end['right'], 0.1);

        // The avatar stays at the bottom of the bubble, above the footer.
        $bubble = $part('Demo', 2, 'bubble-content');
        self::assertEqualsWithDelta($bubble['bottom'], $part('Demo', 2, 'message-avatar')['bottom'], 0.1);
        self::assertGreaterThanOrEqual($bubble['bottom'], $part('Demo', 2, 'message-footer')['top']);

        // The empty avatar keeps the bubbles of a group in one column.
        self::assertEqualsWithDelta($part('Group', 0, 'bubble-content')['left'], $part('Group', 1, 'bubble-content')['left'], 0.1);

        // With no avatar, the bubble is at the side of the message.
        self::assertEqualsWithDelta($part('Header and footer', 1, 'message-content')['right'], $part('Header and footer', 1, 'bubble-content')['right'], 0.1);
        self::assertGreaterThanOrEqual($part('Header and footer', 0, 'message-header')['bottom'], $part('Header and footer', 0, 'bubble-content')['top']);

        // The copy button copies the text of the bubble, and tells it.
        $page->context()->grantPermissions(['clipboard-read', 'clipboard-write']);
        $actions = $region('Actions');
        $actions->getByRole('button', ['name' => 'Copy the message'])->click();
        expect($actions->getByRole('status'))->toHaveText('Copied');
        self::assertSame('Delete the old images to free some space, then start the build again.', $page->evaluate('() => navigator.clipboard.readText()'));

        // The files are on the side of the message.
        self::assertEqualsWithDelta($part('Attachments', 0, 'bubble-content')['right'], $part('Attachments', 0, 'attachment')['right'], 0.1);
        self::assertEqualsWithDelta($part('Attachments', 1, 'bubble-content')['left'], $part('Attachments', 1, 'attachment')['left'], 0.1);

        // The avatar of the assistant is at the top of its answer.
        self::assertEqualsWithDelta($part('Assistant', 1, 'message-content')['top'], $part('Assistant', 1, 'message-avatar')['top'], 0.1);

        // The form adds the message, and only the last message has the footer.
        $send = $region('Send a message');
        $input = $send->getByRole('textbox', ['name' => 'Message']);

        foreach (['Where is my order?', 'It is late.'] as $text) {
            $input->fill($text);
            $input->press('Enter');
            expect($send->getByRole('log')->getByText($text, ['exact' => true]))->toBeVisible();
            expect($input)->toHaveValue('');
        }

        expect($send->getByRole('log')->locator('[data-slot="message"]'))->toHaveCount(2);
        expect($send->getByText('Sent', ['exact' => true]))->toHaveCount(1);

        // In a right-to-left text, the messages of the user are on the left.
        self::assertLessThan($part('RTL', 0, 'bubble-content')['left'], $part('RTL', 1, 'bubble-content')['left']);
        self::assertLessThan($part('RTL', 1, 'bubble-content')['left'], $part('RTL', 1, 'message-avatar')['right']);
    }

    public function testBubble(): void
    {
        $page = $this->visitComponent('bubble');
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $bubbles = static fn (string $name) => $region($name)->locator('[data-slot="bubble"]');

        // Each bubble is on its side. A short text has its own width, and a long one has 80%.
        $chat = $region('Alignment')->locator('.max-w-sm')->evaluate($box);
        $short = $bubbles('Alignment')->nth(0)->evaluate($box);
        $long = $bubbles('Alignment')->nth(1)->evaluate($box);
        self::assertEqualsWithDelta($chat['left'], $short['left'], 0.1);
        self::assertEqualsWithDelta($chat['right'], $long['right'], 0.1);
        self::assertLessThan($long['width'], $short['width']);
        self::assertEqualsWithDelta($chat['width'] * 0.8, $long['width'], 1);

        // The ghost bubble takes the full width.
        self::assertGreaterThan($chat['width'] * 0.8, $bubbles('Variants')->nth(6)->evaluate($box)['width']);

        // The reactions overlap the edge of the content, and stay in the box of the bubble.
        foreach ([0 => 'bottom', 1 => 'bottom', 2 => 'top'] as $index => $side) {
            $bubble = $bubbles('Reactions')->nth($index);
            $outer = $bubble->evaluate($box);
            $content = $bubble->locator('[data-slot="bubble-content"]')->evaluate($box);
            $reactions = $bubble->locator('[data-slot="bubble-reactions"]')->evaluate($box);
            self::assertEqualsWithDelta($outer[$side], $reactions[$side], 0.1);
            self::assertEqualsWithDelta(6, 'top' === $side ? $reactions['bottom'] - $content['top'] : $content['bottom'] - $reactions['top'], 0.1);
        }

        expect($region('Reactions')->getByRole('img', ['name' => 'Reaction: eyes']))->toBeVisible();

        // A press of a reaction button needs no request.
        $toggle = $region('Reaction buttons')->getByRole('button', ['name' => 'Thumbs up']);
        $toggle->click();
        expect($toggle)->toHaveAttribute('aria-pressed', 'true');

        // A suggested reply is a button with the name of its text, and a hover color.
        $replies = $region('Links and buttons');
        $reply = $replies->getByRole('button', ['name' => 'I forgot my password.']);
        $color = $reply->evaluate('el => getComputedStyle(el).backgroundColor');
        $reply->hover();
        expect($reply)->not()->toHaveCSS('background-color', $color);
        $reply->focus();
        $page->keyboard()->press('Tab');
        expect($replies->getByRole('button', ['name' => 'I want to change my order.']))->toHaveCSS('outline-style', 'solid');
        expect($replies->getByRole('link', ['name' => 'Read the help pages']))->toBeVisible();

        // The button shows the end of a long message, and hides it again.
        $more = $region('Show more');
        $end = $more->locator('[data-slot="collapsible-panel"]');
        expect($end)->toBeHidden();
        $more->getByRole('button', ['name' => 'Show more'])->click();
        expect($end)->toBeVisible();
        $more->getByRole('button', ['name' => 'Show less'])->click();
        expect($end)->toBeHidden();

        $region('Popover')->getByRole('button', ['name' => 'Show the details'])->click();
        expect($page->getByText('The photo has 24 MB. The limit is 10 MB.'))->toBeVisible();
        $page->keyboard()->press('Escape');

        $region('Tooltip')->getByRole('button', ['name' => '3 rockets: Lena, Omar and Ines'])->hover();
        expect($page->locator('[data-slot="tooltip-popup"]'))->toBeVisible();

        // In a right-to-left text, the messages of the user are on the left.
        $rtl = $bubbles('RTL');
        self::assertLessThan($rtl->nth(0)->evaluate($box)['left'], $rtl->nth(1)->evaluate($box)['left']);
    }

    public function testSeparator(): void
    {
        $page = $this->visitComponent('separator');

        expect($page->getByRole('separator'))->toHaveAttribute('aria-orientation', 'vertical');
    }

    public function testSkeleton(): void
    {
        $page = $this->visitComponent('skeleton');

        // The sizes of the shadcn/ui demo: a 48px circle and two lines.
        $demo = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="skeleton"]');
        expect($demo)->toHaveCount(3);
        expect($demo->nth(0))->toHaveCSS('animation-name', 'pulse');
        expect($demo->nth(0))->toHaveCSS('width', '48px');
        expect($demo->nth(0))->toHaveCSS('height', '48px');
        expect($demo->nth(1))->toHaveCSS('width', '250px');
        expect($demo->nth(1))->toHaveCSS('height', '16px');
        expect($demo->nth(2))->toHaveCSS('width', '200px');
        expect($demo->nth(2))->toHaveCSS('height', '16px');

        // The other examples of shadcn/ui. Avatar: a 40px circle.
        $avatar = $page->getByRole('region', ['name' => 'Avatar', 'exact' => true])->locator('[data-slot="skeleton"]');
        expect($avatar->nth(0))->toHaveCSS('width', '40px');
        expect($avatar->nth(0))->toHaveCSS('height', '40px');
        expect($avatar->nth(1))->toHaveCSS('width', '150px');

        // Card: a 16:9 image inside the 16px padding of a 320px card.
        $card = $page->getByRole('region', ['name' => 'Card', 'exact' => true])->locator('[data-slot="skeleton"]');
        expect($card->nth(0))->toHaveCSS('width', '192px');
        expect($card->nth(2))->toHaveCSS('width', '288px');
        expect($card->nth(2))->toHaveCSS('height', '162px');

        // Text: the last line is 3/4 of the 320px column.
        $text = $page->getByRole('region', ['name' => 'Text', 'exact' => true])->locator('[data-slot="skeleton"]');
        expect($text->nth(2))->toHaveCSS('width', '240px');

        // Form: a 32px field and a 96px button.
        $form = $page->getByRole('region', ['name' => 'Form', 'exact' => true])->locator('[data-slot="skeleton"]');
        expect($form->nth(1))->toHaveCSS('width', '320px');
        expect($form->nth(1))->toHaveCSS('height', '32px');
        expect($form->nth(4))->toHaveCSS('width', '96px');

        // Table: five rows of three columns in 384px.
        $table = $page->getByRole('region', ['name' => 'Table', 'exact' => true])->locator('[data-slot="skeleton"]');
        expect($table)->toHaveCount(15);
        expect($table->nth(0))->toHaveCSS('width', '176px');
        expect($table->nth(1))->toHaveCSS('width', '96px');
        expect($table->nth(2))->toHaveCSS('width', '80px');
    }

    public function testSkeletonInARightToLeftText(): void
    {
        $page = $this->visitComponent('skeleton');
        $rtl = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->locator('[data-slot="skeleton"]');

        // The circle is on the right of the lines.
        $circle = $rtl->nth(0)->evaluate('el => el.getBoundingClientRect().left');
        $line = $rtl->nth(1)->evaluate('el => el.getBoundingClientRect().left');
        self::assertGreaterThan($line, $circle);
    }

    public function testBadge(): void
    {
        $page = $this->visitComponent('badge');

        // The four variants, with the height of the shadcn/ui badge.
        $demo = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="badge"]');
        expect($demo)->toHaveCount(4);
        expect($demo->nth(0))->toHaveCSS('height', '20px');
        expect($demo->nth(0))->toHaveCSS('font-size', '12px');

        // Tailwind generates the colors of each variant from the theme.
        $transparent = 'rgba(0, 0, 0, 0)';
        expect($demo->nth(0))->not()->toHaveCSS('background-color', $transparent);
        expect($demo->nth(1))->toHaveAttribute('data-variant', 'secondary');
        expect($demo->nth(1))->not()->toHaveCSS('background-color', $transparent);
        expect($demo->nth(2))->not()->toHaveCSS('background-color', $transparent);
        expect($demo->nth(3))->toHaveCSS('background-color', $transparent);
        expect($demo->nth(3))->not()->toHaveCSS('border-top-color', $transparent);

        // An icon has the size of the badge, not its own size.
        $icon = $page->getByRole('region', ['name' => 'With an icon', 'exact' => true])->locator('[data-slot="badge"] > svg');
        expect($icon->nth(0))->toHaveCSS('width', '12px');
        expect($icon->nth(0))->toHaveCSS('height', '12px');

        // A badge that is a link has a hover color.
        $link = $page->getByRole('region', ['name' => 'Link', 'exact' => true])->getByRole('link', ['name' => 'Open link']);
        expect($link)->toHaveAttribute('data-slot', 'badge');
        $color = $link->evaluate('el => getComputedStyle(el).backgroundColor');
        $link->hover();
        expect($link)->not()->toHaveCSS('background-color', $color);
    }

    public function testAlert(): void
    {
        $page = $this->visitComponent('alert');
        $box = <<<'JS'
            el => {
                const { left, right, width, height } = el.getBoundingClientRect()

                return { left, right, width, height }
            }
            JS;

        // The icon has its size, and the title and the description are in one column after it.
        $basic = $page->getByRole('region', ['name' => 'Basic', 'exact' => true])->getByRole('alert');
        $icon = $basic->locator('svg')->evaluate($box);
        $title = $basic->locator('[data-slot="alert-title"]')->evaluate($box);
        $description = $basic->locator('[data-slot="alert-description"]')->evaluate($box);
        self::assertEqualsWithDelta(16, $icon['width'], 0.1);
        self::assertEqualsWithDelta(16, $icon['height'], 0.1);
        self::assertEqualsWithDelta($title['left'], $description['left'], 0.1);
        self::assertGreaterThan($icon['right'], $title['left']);

        // The action is at the end of the line (`end-3` and the border), and the title ends before it.
        $example = $page->getByRole('region', ['name' => 'Action', 'exact' => true])->getByRole('alert');
        $alert = $example->evaluate($box);
        $action = $example->locator('[data-slot="alert-action"]')->evaluate($box);
        $title = $example->locator('[data-slot="alert-title"]')->evaluate($box);
        self::assertEqualsWithDelta(13, $alert['right'] - $action['right'], 0.1);
        self::assertLessThanOrEqual($action['left'], $title['right']);

        // In a right-to-left text, the action is on the left and the icon is on the right of the title.
        $rtl = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->getByRole('alert')->nth(1);
        $alert = $rtl->evaluate($box);
        $action = $rtl->locator('[data-slot="alert-action"]')->evaluate($box);
        $title = $rtl->locator('[data-slot="alert-title"]')->evaluate($box);
        $icon = $rtl->locator('svg')->evaluate($box);
        self::assertEqualsWithDelta(13, $action['left'] - $alert['left'], 0.1);
        self::assertGreaterThanOrEqual($action['right'], $title['left']);
        self::assertGreaterThan($title['right'], $icon['left']);

        // A link of the description is underlined.
        $link = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="alert-description"] a');
        expect($link)->toHaveCSS('text-decoration-line', 'underline');

        // The destructive variant has its own color.
        $color = $basic->locator('[data-slot="alert-title"]')->evaluate('el => getComputedStyle(el).color');
        $destructive = $page->getByRole('region', ['name' => 'Destructive', 'exact' => true])->locator('[data-slot="alert-title"]');
        expect($destructive)->not()->toHaveCSS('color', $color);
    }

    public function testKbd(): void
    {
        $page = $this->visitComponent('kbd');

        // The keys of the hero, with the size of the shadcn/ui key and the muted background.
        $keys = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="kbd"]');
        expect($keys)->toHaveCount(6);
        expect($keys->nth(0))->toHaveCSS('height', '20px');
        expect($keys->nth(0))->toHaveCSS('min-width', '20px');
        expect($keys->nth(0))->toHaveCSS('font-size', '12px');
        expect($keys->nth(0))->not()->toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');

        // A key and its group have the font of the text around them, not the monospace font of a <kbd>.
        self::assertTrue($keys->nth(0)->evaluate('el => getComputedStyle(el).fontFamily === getComputedStyle(el.closest("[data-slot=kbd-group]").parentElement).fontFamily'));
        self::assertTrue($keys->nth(0)->evaluate('el => !getComputedStyle(el).fontFamily.includes("monospace")'));

        // A group puts its keys in one row.
        $group = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="kbd-group"]')->nth(1);
        $first = $group->locator('[data-slot="kbd"]')->nth(0)->boundingBox();
        $last = $group->locator('[data-slot="kbd"]')->nth(1)->boundingBox();
        self::assertNotNull($first);
        self::assertNotNull($last);
        self::assertSame($first['y'], $last['y']);
        self::assertGreaterThan($first['x'], $last['x']);

        // An icon has the size of the text of the key.
        $icon = $page->getByRole('region', ['name' => 'With an icon', 'exact' => true])->locator('[data-slot="kbd"] svg');
        expect($icon->nth(0))->toHaveCSS('width', '12px');
        expect($icon->nth(0))->toHaveCSS('height', '12px');

        // A key takes no pointer events: a click on the key of an input focuses the input.
        $region = $page->getByRole('region', ['name' => 'Input', 'exact' => true]);
        $key = $region->locator('[data-slot="kbd"]')->nth(0);
        $key->scrollIntoViewIfNeeded();
        $box = $key->boundingBox();
        self::assertNotNull($box);
        $page->mouse()->click($box['x'] + $box['width'] / 2, $box['y'] + $box['height'] / 2);
        expect($region->getByRole('textbox', ['name' => 'Search']))->toBeFocused();
    }

    public function testCard(): void
    {
        $page = $this->visitComponent('card');
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom } = el.getBoundingClientRect()

                return { left, right, top, bottom }
            }
            JS;

        // The parts have the space of the card on their sides (and the border), and the action is at
        // the end of the line of the title.
        $demo = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="card"]');
        $card = $demo->evaluate($box);
        $title = $demo->locator('[data-slot="card-title"]')->evaluate($box);
        $action = $demo->locator('[data-slot="card-action"]')->evaluate($box);
        self::assertEqualsWithDelta(17, $title['left'] - $card['left'], 0.1);
        self::assertEqualsWithDelta(17, $title['top'] - $card['top'], 0.1);
        self::assertEqualsWithDelta(17, $card['right'] - $action['right'], 0.1);
        self::assertEqualsWithDelta($title['top'], $action['top'], 0.1);
        self::assertLessThanOrEqual($action['left'], $title['right']);

        // The footer touches the bottom and the sides of the card.
        $footer = $demo->locator('[data-slot="card-footer"]')->evaluate($box);
        self::assertEqualsWithDelta(1, $card['bottom'] - $footer['bottom'], 0.1);
        self::assertEqualsWithDelta(1, $footer['left'] - $card['left'], 0.1);

        // The parts follow `size` and `--card-spacing`.
        foreach (['Small' => 13, 'Spacing' => 33] as $name => $space) {
            $example = $page->getByRole('region', ['name' => $name, 'exact' => true])->locator('[data-slot="card"]');
            $card = $example->evaluate($box);
            $title = $example->locator('[data-slot="card-title"]')->evaluate($box);
            self::assertEqualsWithDelta($space, $title['left'] - $card['left'], 0.1, $name);
            self::assertEqualsWithDelta($space, $title['top'] - $card['top'], 0.1, $name);
        }

        // The content touches the sides of the card and the footer.
        $edge = $page->getByRole('region', ['name' => 'Edge to edge', 'exact' => true])->locator('[data-slot="card"]');
        $card = $edge->evaluate($box);
        $terms = $edge->getByRole('region', ['name' => 'Terms'])->evaluate($box);
        $footer = $edge->locator('[data-slot="card-footer"]')->evaluate($box);
        self::assertEqualsWithDelta(1, $terms['left'] - $card['left'], 0.1);
        self::assertEqualsWithDelta(1, $card['right'] - $terms['right'], 0.1);
        self::assertEqualsWithDelta($footer['top'], $terms['bottom'], 0.1);

        // The image touches the top and the sides of the card.
        $example = $page->getByRole('region', ['name' => 'Image', 'exact' => true])->locator('[data-slot="card"]');
        $card = $example->evaluate($box);
        $image = $example->locator('img')->evaluate($box);
        self::assertEqualsWithDelta(1, $image['top'] - $card['top'], 0.1);
        self::assertEqualsWithDelta(1, $image['left'] - $card['left'], 0.1);
        self::assertEqualsWithDelta(1, $card['right'] - $image['right'], 0.1);

        // In a right-to-left text, the action is on the left of the title.
        $rtl = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->locator('[data-slot="card"]');
        $action = $rtl->locator('[data-slot="card-action"]')->evaluate($box);
        $title = $rtl->locator('[data-slot="card-title"]')->evaluate($box);
        self::assertEqualsWithDelta(17, $action['left'] - $rtl->evaluate($box)['left'], 0.1);
        self::assertLessThanOrEqual($title['left'], $action['right']);
    }

    public function testAspectRatio(): void
    {
        $page = $this->visitComponent('aspect-ratio');
        $size = <<<'JS'
            el => {
                const { width, height } = el.getBoundingClientRect()

                return { width, height }
            }
            JS;

        // The width comes from the parent, and the ratio gives the height.
        $boxes = ['Demo' => [384, 216], 'Square' => [192, 192], 'Portrait' => [160, 284.44], 'RTL' => [384, 216]];

        foreach ($boxes as $name => [$width, $height]) {
            $example = $page->getByRole('region', ['name' => $name, 'exact' => true]);
            $box = $example->locator('[data-slot="aspect-ratio"]')->evaluate($size);
            self::assertEqualsWithDelta($width, $box['width'], 0.1, $name);
            self::assertEqualsWithDelta($height, $box['height'], 0.1, $name);

            // The image fills the box, with any ratio of its own.
            $image = $example->locator('[data-slot="aspect-ratio"] > img')->evaluate($size);
            self::assertEqualsWithDelta($width, $image['width'], 0.1, $name);
            self::assertEqualsWithDelta($height, $image['height'], 0.1, $name);
        }
    }

    public function testEmpty(): void
    {
        $page = $this->visitComponent('empty');
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $middle = static fn (array $box): float => ($box['left'] + $box['right']) / 2;

        // The parts are in a column, in the middle of the empty state.
        $demo = $page->getByRole('region', ['name' => 'Demo'])->locator('[data-slot="empty"]');
        $empty = $demo->evaluate($box);
        $bottom = $empty['top'];

        foreach (['empty-media', 'empty-title', 'empty-description', 'empty-content'] as $slot) {
            $part = $demo->locator(\sprintf('[data-slot="%s"]', $slot))->evaluate($box);
            self::assertEqualsWithDelta($middle($empty), $middle($part), 0.6, $slot);
            self::assertGreaterThanOrEqual($bottom, $part['top'], $slot);
            $bottom = $part['bottom'];
        }

        // The icon variant is a square of 32px, and its icon has 16px.
        $media = $demo->locator('[data-slot="empty-media"]')->evaluate($box);
        $icon = $demo->locator('[data-slot="empty-media"] svg')->evaluate($box);
        self::assertEqualsWithDelta(32, $media['width'], 0.1);
        self::assertEqualsWithDelta(32, $media['height'], 0.1);
        self::assertEqualsWithDelta(16, $icon['width'], 0.1);
        self::assertEqualsWithDelta(16, $icon['height'], 0.1);

        // Only the outline has a border, and it is dashed.
        $outline = $page->getByRole('region', ['name' => 'Outline', 'exact' => true])->locator('[data-slot="empty"]');
        expect($outline)->toHaveCSS('border-top-width', '1px');
        expect($outline)->toHaveCSS('border-top-style', 'dashed');
        expect($demo)->toHaveCSS('border-top-width', '0px');

        // In a table, the empty state spans the columns, and its title has the color of the text.
        $region = $page->getByRole('region', ['name' => 'In a table', 'exact' => true]);
        $table = $region->locator('table')->evaluate($box);
        $empty = $region->locator('[data-slot="empty"]')->evaluate($box);
        self::assertEqualsWithDelta($middle($table), $middle($empty), 0.6);
        $color = $demo->locator('[data-slot="empty-title"]')->evaluate('el => getComputedStyle(el).color');
        expect($region->locator('[data-slot="empty-title"]'))->toHaveCSS('color', $color);

        // In a right-to-left text, the first button is on the right.
        $buttons = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->locator('[data-slot="empty-content"] button');
        self::assertGreaterThan($buttons->nth(1)->evaluate($box)['right'], $buttons->nth(0)->evaluate($box)['left']);
    }

    public function testItem(): void
    {
        $page = $this->visitComponent('item');
        $box = <<<'JS'
            el => {
                const { left, right, top, bottom, width, height } = el.getBoundingClientRect()

                return { left, right, top, bottom, width, height }
            }
            JS;
        $region = static fn (string $name) => $page->getByRole('region', ['name' => $name, 'exact' => true]);
        $part = static fn (string $name, string $slot) => $region($name)->locator(\sprintf('[data-slot="%s"]', $slot))->first();

        // The media, the content and the actions are in a row, and the content takes the free width.
        $item = $part('Icon', 'item')->evaluate($box);
        $media = $part('Icon', 'item-media')->evaluate($box);
        $content = $part('Icon', 'item-content')->evaluate($box);
        $actions = $part('Icon', 'item-actions')->evaluate($box);
        self::assertEqualsWithDelta(12, $content['left'] - $media['right'], 0.6);
        self::assertEqualsWithDelta(12, $actions['left'] - $content['right'], 0.6);
        self::assertEqualsWithDelta(17, $item['right'] - $actions['right'], 0.6);
        self::assertEqualsWithDelta(16, $part('Icon', 'item-media')->locator('svg')->evaluate($box)['width'], 0.1);

        // Only the outline has a visible border, and only the muted item has a background.
        $variants = $region('Variants')->locator('[data-slot="item"]');
        $transparent = 'rgba(0, 0, 0, 0)';
        expect($variants->nth(0))->toHaveCSS('border-top-color', $transparent);
        expect($variants->nth(0))->toHaveCSS('background-color', $transparent);
        expect($variants->nth(1))->not()->toHaveCSS('border-top-color', $transparent);
        expect($variants->nth(2))->not()->toHaveCSS('background-color', $transparent);

        // The size of the item gives the size of its image.
        $images = $region('Sizes')->locator('[data-slot="item-media"] img');

        foreach ([40, 32, 24] as $index => $size) {
            $image = $images->nth($index)->evaluate($box);
            self::assertEqualsWithDelta($size, $image['width'], 0.1);
            self::assertEqualsWithDelta($size, $image['height'], 0.1);
        }

        // A group is a list with three items, and its lines are not in the accessibility tree.
        $list = $region('Group')->getByRole('list', ['name' => 'Members']);
        expect($list->getByRole('listitem'))->toHaveCount(3);
        expect($list->locator('[data-slot="item-separator"]'))->toHaveCount(2);
        expect($list->getByRole('separator'))->toHaveCount(0);

        // The header and the footer are as wide as the content box of the item.
        $item = $part('Header and footer', 'item')->evaluate($box);
        $header = $part('Header and footer', 'item-header')->evaluate($box);
        $content = $part('Header and footer', 'item-content')->evaluate($box);
        $footer = $part('Header and footer', 'item-footer')->evaluate($box);
        self::assertEqualsWithDelta($item['width'] - 34, $header['width'], 0.6);
        self::assertEqualsWithDelta($item['width'] - 34, $footer['width'], 0.6);
        self::assertGreaterThanOrEqual($header['bottom'], $content['top']);
        self::assertGreaterThanOrEqual($content['bottom'], $footer['top']);

        // An item that is a link gets a background on hover.
        $link = $region('Link')->getByRole('listitem')->first()->getByRole('link');
        expect($link)->toHaveCSS('background-color', $transparent);
        $link->hover();
        expect($link)->not()->toHaveCSS('background-color', $transparent);

        // In a menu, the item has no space of its own, and its description has the highlight color.
        $region('In a menu')->getByRole('button', ['name' => 'Assign to'])->click();
        $option = $page->getByRole('menuitem')->first();
        expect($option->locator('[data-slot="item"]'))->toHaveCSS('padding-left', '0px');
        // A hover while the menu opens can miss the item. Playwright then scrolls the page, the menu
        // moves to the other side of its trigger, and the item is not under the pointer any more.
        $this->waitForAnimations($page->locator('[data-slot="menu-popup"]:popover-open'));
        $option->hover();
        expect($option)->toHaveAttribute('data-highlighted', '');
        $color = $option->evaluate('el => getComputedStyle(el).color');
        expect($option->locator('[data-slot="item-description"]'))->toHaveCSS('color', $color);
        $page->keyboard()->press('Escape');

        // In a right-to-left text, the media is on the right and the actions are on the left.
        self::assertGreaterThan($part('RTL', 'item-content')->evaluate($box)['right'], $part('RTL', 'item-media')->evaluate($box)['left']);
        self::assertLessThan($part('RTL', 'item-content')->evaluate($box)['left'], $part('RTL', 'item-actions')->evaluate($box)['right']);
    }

    public function testSpinner(): void
    {
        $page = $this->visitComponent('spinner');

        // The spinner turns, and it has a name for a screen reader.
        $spinner = $page->getByRole('region', ['name' => 'Demo'])->getByRole('status', ['name' => 'Loading']);
        expect($spinner)->toBeVisible();
        expect($spinner)->toHaveCSS('width', '16px');
        expect($spinner)->toHaveCSS('animation-name', 'spin');

        // The ring and its line fill the box of the icon: a small spinner stays easy to see.
        $ring = $spinner->evaluate('el => el.querySelector("path").getBBox().width + parseFloat(getComputedStyle(el).strokeWidth)');
        self::assertEqualsWithDelta($spinner->evaluate('el => el.viewBox.baseVal.width'), $ring, 0.1);

        // The size of the caller, and the size of a badge.
        $sizes = $page->getByRole('region', ['name' => 'Size', 'exact' => true])->locator('[data-slot="spinner"]');
        expect($sizes->nth(0))->toHaveCSS('width', '12px');
        expect($sizes->nth(3))->toHaveCSS('width', '32px');
        $badge = $page->getByRole('region', ['name' => 'Badge', 'exact' => true])->locator('[data-slot="spinner"]');
        expect($badge->nth(0))->toHaveCSS('width', '12px');

        // The name of a button is its text only: the spinner in it is hidden from a screen reader.
        expect($page->getByRole('button', ['name' => 'Please wait', 'exact' => true]))->toBeVisible();

        // The spinner shows at the click, and it hides when the server answers.
        $region = $page->getByRole('region', ['name' => 'While an event runs']);
        $button = $region->getByRole('button');
        expect($region->locator('[data-slot="spinner"]'))->toBeHidden();
        $shown = $button->evaluate('(el) => { el.click(); return el.querySelector("[data-slot=spinner]").checkVisibility() }');
        self::assertTrue($shown);
        expect($region->getByRole('button', ['name' => 'Save', 'exact' => true]))->withTimeout(10_000)->toBeVisible();
        expect($region->locator('[data-slot="spinner"]'))->toBeHidden();
    }

    public function testLabel(): void
    {
        $page = $this->visitComponent('label');

        // A click on the text gives the focus to the control, and the text is its name.
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $text = $demo->getByText('Your email address');
        $text->click();
        expect($demo->getByRole('textbox', ['name' => 'Your email address']))->toBeFocused();

        // A checkbox in the label, and a checkbox next to the label.
        $around = $page->getByRole('region', ['name' => 'Checkbox', 'exact' => true]);
        $around->getByText('Accept terms and conditions')->click();
        expect($around->getByRole('checkbox', ['name' => 'Accept terms and conditions']))->toHaveAttribute('aria-checked', 'true');

        $sibling = $page->getByRole('region', ['name' => 'Sibling control', 'exact' => true]);
        $sibling->getByText('Send me product updates')->click();
        expect($sibling->getByRole('checkbox', ['name' => 'Send me product updates']))->toHaveAttribute('aria-checked', 'true');

        // The label of a disabled control looks disabled: around, after and before the control.
        $disabled = $page->getByRole('region', ['name' => 'Disabled', 'exact' => true]);
        // The pixel of a color: the browser writes the same color in more than one format.
        $pixel = <<<'JS'
            el => {
                const context = document.createElement('canvas').getContext('2d')
                context.fillStyle = getComputedStyle(el).color
                context.fillRect(0, 0, 1, 1)

                return [...context.getImageData(0, 0, 1, 1).data].join()
            }
            JS;
        $color = $disabled->evaluate(<<<JS
            el => {
                const probe = el.appendChild(document.createElement('span'))
                probe.style.color = 'var(--disabled-foreground, var(--muted-foreground))'
                const color = ({$pixel})(probe)
                probe.remove()

                return color
            }
            JS);
        self::assertNotSame($color, $text->evaluate($pixel));

        foreach (['Around the control', 'After the control', 'Before the control'] as $label) {
            self::assertSame($color, $disabled->getByText($label)->evaluate($pixel), $label);
        }

        // With an opacity in the theme, the label dims its text but not the control in it, which
        // has its own opacity.
        $disabled->evaluate("el => el.style.setProperty('--disabled-opacity', '0.5')");
        $label = $disabled->getByText('Around the control');
        expect($label)->toHaveCSS('opacity', '1');
        self::assertMatchesRegularExpression('/,12[78]$/', $label->evaluate($pixel));
        expect($disabled->getByText('After the control'))->toHaveCSS('opacity', '0.5');
        expect($disabled->getByText('Before the control'))->toHaveCSS('opacity', '0.5');

        // A disabled part of an enabled control, for example an item of a select, changes nothing.
        $enabled = $around->getByText('Accept terms and conditions');
        $before = $enabled->evaluate($pixel);
        $enabled->evaluate("el => el.querySelector('[role=checkbox]').appendChild(document.createElement('span')).setAttribute('data-disabled', '')");
        self::assertSame($before, $enabled->evaluate($pixel));

        // A click on the label of a disabled checkbox does not check it. The enabled
        // checkbox changes after these clicks: the browser is done with them.
        $disabled->getByText('Around the control')->click(['force' => true]);
        $disabled->getByText('After the control')->click(['force' => true]);
        $around->getByText('Accept terms and conditions')->click();
        expect($around->getByRole('checkbox'))->toHaveAttribute('aria-checked', 'false');
        expect($disabled->getByRole('checkbox', ['name' => 'Around the control']))->toHaveAttribute('aria-checked', 'false');
        expect($disabled->getByRole('checkbox', ['name' => 'After the control']))->toHaveAttribute('aria-checked', 'false');

        // The field links its label to its control.
        $field = $page->getByRole('region', ['name' => 'In a field', 'exact' => true]);
        $field->getByText('Full name')->click();
        expect($field->getByRole('textbox', ['name' => 'Full name']))->toBeFocused();

        // In a right-to-left text, the checkbox is on the right of its text.
        $rtl = $page->getByRole('region', ['name' => 'RTL', 'exact' => true])->locator('[data-slot="label"]');
        self::assertTrue($rtl->evaluate(<<<'JS'
            el => {
                const range = document.createRange()
                range.selectNodeContents([...el.childNodes].findLast(node => node.nodeType === Node.TEXT_NODE && node.data.trim()))

                return el.querySelector('[role="checkbox"]').getBoundingClientRect().left >= range.getBoundingClientRect().right
            }
            JS));
    }

    public function testFieldset(): void
    {
        $page = $this->visitComponent('fieldset');

        expect($page->getByRole('group', ['name' => 'Billing details']))->toBeVisible();
        expect($page->getByRole('textbox', ['name' => 'Company']))->toBeEnabled();
    }

    public function testMeter(): void
    {
        $page = $this->visitComponent('meter');

        $meter = $page->getByRole('meter', ['name' => 'Storage Used']);
        expect($meter)->toHaveAttribute('aria-valuenow', '24');
        expect($meter)->toContainText('24%');
    }

    public function testProgress(): void
    {
        $page = $this->visitComponent('progress');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $progress = $hero->getByRole('progressbar', ['name' => 'Export data']);
        expect($progress)->toHaveAttribute('data-progressing', '');
        self::assertGreaterThanOrEqual(20, (int) $progress->getAttribute('aria-valuenow'));

        // The value grows each second, as in the Base UI demo.
        $page->waitForFunction('() => Number(document.querySelector(\'[role="progressbar"]\').getAttribute("aria-valuenow")) > 45', null, ['timeout' => 30_000]);
        expect($progress)->toContainText('%');

        // At 100, the progress is complete.
        $page->waitForFunction('() => Number(document.querySelector(\'[role="progressbar"]\').getAttribute("aria-valuenow")) === 100', null, ['timeout' => 60_000]);
        expect($progress)->toHaveAttribute('data-complete', '');
        expect($progress)->not()->toHaveAttribute('data-progressing', '');
    }
}
