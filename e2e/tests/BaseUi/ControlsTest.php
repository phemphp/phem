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

final class ControlsTest extends BaseUiTestCase
{
    public function testToggle(): void
    {
        $page = $this->visitComponent('toggle');

        $toggle = $page->getByRole('button', ['name' => 'Favorite']);
        expect($toggle)->toHaveAttribute('aria-pressed', 'false');

        $toggle->click();
        expect($toggle)->toHaveAttribute('aria-pressed', 'true');
        expect($toggle)->toHaveAttribute('data-pressed', '');

        $page->keyboard()->press('Space');
        expect($toggle)->toHaveAttribute('aria-pressed', 'false');
    }

    public function testSwitch(): void
    {
        $page = $this->visitComponent('switch');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $switch = $hero->getByRole('switch', ['name' => 'Notifications']);
        expect($switch)->toHaveAttribute('aria-checked', 'true');
        expect($switch)->toHaveAttribute('data-checked', '');

        // A click on the text of the label toggles it.
        $hero->getByText('Notifications')->click();
        expect($switch)->toHaveAttribute('aria-checked', 'false');
        expect($switch)->toHaveAttribute('data-unchecked', '');

        $page->keyboard()->press('Space');
        expect($switch)->toHaveAttribute('aria-checked', 'true');
    }

    public function testSwitchExamples(): void
    {
        $page = $this->visitComponent('switch');

        // A native button with a sibling label.
        $native = $page->getByRole('region', ['name' => 'Rendering as a native button'])->getByRole('switch', ['name' => 'Notifications']);
        self::assertSame('BUTTON', $native->evaluate('el => el.tagName'));
        $page->locator('label[for="notifications-switch"]')->click();
        expect($native)->toHaveAttribute('aria-checked', 'true');
        $page->keyboard()->press('Space');
        expect($native)->toHaveAttribute('aria-checked', 'false');

        // In a Field: the form gets the value.
        $field = $page->getByRole('region', ['name' => 'Form integration'])->getByRole('switch', ['name' => 'Notifications']);
        $field->click();
        expect($field)->toHaveAttribute('aria-checked', 'true');
        expect($page->locator('input[name="notifications"]'))->toBeChecked();
    }

    public function testAClickOnTheLabelOfASwitchShowsNoFocusRing(): void
    {
        $page = $this->visitComponent('switch', newBrowser: true);
        $region = $page->getByRole('region', ['name' => 'Labeling a switch']);
        $switch = $region->getByRole('switch', ['name' => 'Notifications']);

        // The first click of the page, on the middle of the text of the label (not on the switch):
        // the switch gets the focus and shows no ring, as after a click on the switch itself.
        $point = $region->getByText('Notifications', ['exact' => true])->evaluate(<<<'JS'
            label => {
                const text = [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '')
                const range = document.createRange()
                range.selectNodeContents(text)
                const rect = range.getBoundingClientRect()

                return [rect.x + rect.width / 2, rect.y + rect.height / 2]
            }
            JS);
        $page->mouse()->click($point[0], $point[1]);
        expect($switch)->toHaveAttribute('aria-checked', 'true');
        expect($switch)->toBeFocused();
        self::assertFalse($switch->evaluate("el => el.matches(':focus-visible')"));
    }

    /**
     * A switch of `phem-theme` is on when the page is dark, also with the theme of the system. A
     * click stores the dark or the light theme, and the other tabs get it.
     */
    public function testThemeSwitch(): void
    {
        $page = $this->visitComponent('switch', newBrowser: true);
        $page->emulateMedia(['colorScheme' => 'dark']);

        $region = $page->getByRole('region', ['name' => 'Switching the theme']);
        $switch = $region->getByRole('switch', ['name' => 'Dark mode']);
        $html = $page->locator('html');
        expect($html)->toHaveAttribute('data-theme', 'dark');
        expect($switch)->toHaveAttribute('aria-checked', 'true');

        // The system changes, and no choice is stored.
        $page->emulateMedia(['colorScheme' => 'light']);
        expect($switch)->toHaveAttribute('aria-checked', 'false');
        self::assertNull($page->evaluate("localStorage.getItem('phem-theme')"));

        // A click on the text of the label stores the dark theme.
        $region->getByText('Dark mode')->click();
        expect($switch)->toHaveAttribute('aria-checked', 'true');
        expect($switch)->toHaveAttribute('data-checked', '');
        expect($html)->toHaveAttribute('data-theme', 'dark');
        self::assertSame('dark', $page->evaluate("localStorage.getItem('phem-theme')"));

        // Another browsing context of the page (as another tab) gets the choice, and its change.
        $page->evaluate('() => document.body.append(Object.assign(document.createElement("iframe"), { id: "other", src: location.href }))');
        $other = $page->frameLocator('#other');
        $otherSwitch = $other->getByRole('region', ['name' => 'Switching the theme'])->getByRole('switch', ['name' => 'Dark mode']);
        expect($otherSwitch)->toHaveAttribute('aria-checked', 'true');

        $switch->focus();
        $page->keyboard()->press('Space');
        expect($switch)->toHaveAttribute('aria-checked', 'false');
        expect($html)->toHaveAttribute('data-theme', 'light');
        expect($otherSwitch)->toHaveAttribute('aria-checked', 'false');
        expect($other->locator('html'))->toHaveAttribute('data-theme', 'light');

        // A reload keeps the choice.
        $page->reload();
        expect($page->getByRole('region', ['name' => 'Switching the theme'])->getByRole('switch', ['name' => 'Dark mode']))->toHaveAttribute('aria-checked', 'false');
    }

    public function testCheckbox(): void
    {
        $page = $this->visitComponent('checkbox');

        $checkbox = $page->getByRole('region', ['name' => 'Demo'])->getByRole('checkbox', ['name' => 'Enable notifications']);
        expect($checkbox)->toHaveAttribute('aria-checked', 'true');

        $checkbox->click();
        expect($checkbox)->toHaveAttribute('aria-checked', 'false');
        expect($checkbox)->toHaveAttribute('data-unchecked', '');
    }

    public function testCheckboxExamples(): void
    {
        $page = $this->visitComponent('checkbox');

        // An enclosing label: a click on its text checks the checkbox.
        $terms = $page->getByRole('checkbox', ['name' => 'Accept terms and conditions']);
        $page->getByRole('region', ['name' => 'Labeling a checkbox'])->getByText('Accept terms and conditions')->click();
        expect($terms)->toHaveAttribute('aria-checked', 'true');

        // A native button with a sibling label: the label names it, a click on the label and
        // Space check it.
        $native = $page->getByRole('region', ['name' => 'Rendering as a native button'])->getByRole('checkbox', ['name' => 'Enable notifications']);
        self::assertSame('BUTTON', $native->evaluate('el => el.tagName'));
        $page->locator('label[for="notifications-checkbox"]')->click();
        expect($native)->toHaveAttribute('aria-checked', 'true');
        expect($native)->toBeFocused();
        $page->keyboard()->press('Space');
        expect($native)->toHaveAttribute('aria-checked', 'false');

        // In a Field: the label names the checkbox, and the form gets its value.
        $stay = $page->getByRole('checkbox', ['name' => 'Stay logged in for 7 days']);
        $stay->click();
        expect($stay)->toHaveAttribute('aria-checked', 'true');
        expect($page->locator('input[name="stayLoggedIn"]'))->toBeChecked();
    }

    public function testCheckboxGroupKeepsItsValue(): void
    {
        $page = $this->visitComponent('checkbox-group');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $fuji = $hero->getByRole('checkbox', ['name' => 'Fuji']);
        $gala = $hero->getByRole('checkbox', ['name' => 'Gala']);

        expect($fuji)->toHaveAttribute('aria-checked', 'true');
        expect($gala)->toHaveAttribute('aria-checked', 'false');

        $gala->click();
        expect($gala)->toHaveAttribute('aria-checked', 'true');
        expect($fuji)->toHaveAttribute('aria-checked', 'true');
        expect($hero->getByRole('group', ['name' => 'Apples']))->toHaveAttribute('data-phem-checkbox-group-value-value', '["fuji-apple","gala-apple"]');
    }

    public function testABoundCheckboxGroupSendsItsCheckedValuesWithTheNextEvent(): void
    {
        $page = $this->visitComponent('checkbox-group');
        $example = $page->getByRole('region', ['name' => 'Bind to state']);

        $fuji = $example->getByRole('checkbox', ['name' => 'Fuji']);
        $gala = $example->getByRole('checkbox', ['name' => 'Gala']);
        $granny = $example->getByRole('checkbox', ['name' => 'Granny Smith']);
        expect($gala)->toHaveAttribute('aria-checked', 'true');

        $fuji->click();
        $example->getByRole('button', ['name' => 'Save'])->click();
        expect($example->getByRole('status'))->toHaveText('Saved: fuji-apple, gala-apple');

        // A handler that clears the state unchecks the checkboxes.
        $example->getByRole('button', ['name' => 'Clear'])->click();
        expect($example->getByRole('status'))->toHaveCount(0);
        expect($fuji)->toHaveAttribute('aria-checked', 'false');
        expect($gala)->toHaveAttribute('aria-checked', 'false');

        $granny->click();
        $example->getByRole('button', ['name' => 'Save'])->click();
        expect($example->getByRole('status'))->toHaveText('Saved: granny-smith-apple');
    }

    public function testCheckboxGroupWithNativeButtons(): void
    {
        $page = $this->visitComponent('checkbox-group');
        $example = $page->getByRole('region', ['name' => 'Rendering as a native button']);

        $example->locator('label[for="protocol-https"]')->click();
        expect($example->getByRole('checkbox', ['name' => 'HTTPS']))->toHaveAttribute('aria-checked', 'true');
        expect($example->getByRole('group', ['name' => 'Allowed network protocols']))->toHaveAttribute('data-phem-checkbox-group-value-value', '["https"]');
    }

    public function testCheckboxGroupParentCheckbox(): void
    {
        $page = $this->visitComponent('checkbox-group');
        $example = $page->getByRole('region', ['name' => 'Parent checkbox']);

        $apples = $example->getByRole('checkbox', ['name' => 'Apples']);
        $fuji = $example->getByRole('checkbox', ['name' => 'Fuji']);

        $fuji->click();
        expect($apples)->toHaveAttribute('aria-checked', 'mixed');

        // The parent checks all the items, unchecks all of them, then gives back the mixed state.
        $apples->click();
        expect($apples)->toHaveAttribute('aria-checked', 'true');
        expect($example->getByRole('checkbox', ['name' => 'Granny Smith']))->toHaveAttribute('aria-checked', 'true');
        $apples->click();
        expect($apples)->toHaveAttribute('aria-checked', 'false');
        $apples->click();
        expect($apples)->toHaveAttribute('aria-checked', 'mixed');
        expect($fuji)->toHaveAttribute('aria-checked', 'true');
    }

    public function testAClickOnTheLabelOfAParentCheckboxShowsNoFocusRing(): void
    {
        $page = $this->visitComponent('checkbox-group', newBrowser: true);
        $region = $page->getByRole('region', ['name' => 'Parent checkbox']);
        $parent = $region->locator('#parent-apples [role="checkbox"]');
        $label = $region->locator('#parent-apples');
        $label->scrollIntoViewIfNeeded();

        // The first click of the page, on the middle of the text of the label (not on the
        // checkbox): the parent checks all the items, gets the focus and shows no ring.
        $point = $label->evaluate(<<<'JS'
            label => {
                const text = [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '')
                const range = document.createRange()
                range.selectNodeContents(text)
                const rect = range.getBoundingClientRect()

                return [rect.x + rect.width / 2, rect.y + rect.height / 2]
            }
            JS);
        $page->mouse()->click($point[0], $point[1]);
        expect($parent)->toHaveAttribute('aria-checked', 'true');
        expect($region->getByRole('checkbox', ['name' => 'Gala']))->toHaveAttribute('aria-checked', 'true');
        expect($parent)->toBeFocused();
        self::assertFalse($parent->evaluate("el => el.matches(':focus-visible')"));
    }

    public function testCheckboxGroupNestedParentCheckbox(): void
    {
        $page = $this->visitComponent('checkbox-group');
        $example = $page->getByRole('region', ['name' => 'Nested parent checkbox']);

        $all = $example->getByRole('checkbox', ['name' => 'User Permissions']);
        $users = $example->getByRole('checkbox', ['name' => 'Manage Users']);

        // A checkbox of the inner group makes both parents mixed.
        $example->getByRole('checkbox', ['name' => 'Create User'])->click();
        expect($users)->toHaveAttribute('aria-checked', 'mixed');
        expect($all)->toHaveAttribute('aria-checked', 'mixed');

        // The outer parent checks all the checkboxes, also in the inner group.
        $all->click();
        expect($all)->toHaveAttribute('aria-checked', 'true');
        expect($users)->toHaveAttribute('aria-checked', 'true');
        expect($example->getByRole('checkbox', ['name' => 'Assign Roles']))->toHaveAttribute('aria-checked', 'true');

        // An inner checkbox unchecked: the inner parent and the outer parent are mixed.
        $example->getByRole('checkbox', ['name' => 'Delete User'])->click();
        expect($users)->toHaveAttribute('aria-checked', 'mixed');
        expect($all)->toHaveAttribute('aria-checked', 'mixed');
    }

    /**
     * Base UI gives a wrapping `<label>` an id, and links it to the checkbox or the switch with
     * `aria-labelledby`. A `<span role="checkbox">` gets no name from its label without it.
     */
    public function testTheWrappingLabelNamesTheCheckboxAndTheSwitch(): void
    {
        $page = $this->visitComponent('checkbox');
        expect($page->getByRole('region', ['name' => 'Demo'])->getByRole('checkbox', ['name' => 'Enable notifications']))->toHaveCount(1);

        $page = $this->visitComponent('switch');
        expect($page->getByRole('region', ['name' => 'Demo'])->getByRole('switch', ['name' => 'Notifications']))->toHaveCount(1);
    }

    public function testRadioGroup(): void
    {
        $page = $this->visitComponent('radio-group');

        $fuji = $page->getByRole('radio', ['name' => 'Fuji']);
        $gala = $page->getByRole('radio', ['name' => 'Gala']);
        expect($page->getByRole('radiogroup', ['name' => 'Best apple']))->toBeVisible();
        expect($fuji)->toHaveAttribute('aria-checked', 'true');

        $gala->click();
        expect($gala)->toHaveAttribute('aria-checked', 'true');
        expect($fuji)->toHaveAttribute('aria-checked', 'false');

        // The arrow keys check the next radio.
        $page->keyboard()->press('ArrowDown');
        $granny = $page->getByRole('radio', ['name' => 'Granny Smith']);
        expect($granny)->toBeFocused();
        expect($granny)->toHaveAttribute('aria-checked', 'true');
        expect($granny)->toHaveAttribute('data-checked', '');
    }

    public function testRadioGroupExamples(): void
    {
        $page = $this->visitComponent('radio-group');

        // A native button with a sibling label: a click on the label checks it, and the arrow keys
        // move the check.
        $native = $page->getByRole('region', ['name' => 'Rendering as a native button']);
        $hdd = $native->getByRole('radio', ['name' => 'HDD']);
        self::assertSame('BUTTON', $hdd->evaluate('el => el.tagName'));
        $native->locator('label[for="storage-type-hdd"]')->click();
        expect($hdd)->toHaveAttribute('aria-checked', 'true');
        expect($hdd)->toBeFocused();
        $page->keyboard()->press('ArrowUp');
        expect($native->getByRole('radio', ['name' => 'SSD']))->toHaveAttribute('aria-checked', 'true');

        // In a Field and a Fieldset: the form gets the value.
        $form = $page->getByRole('region', ['name' => 'Form integration']);
        $form->getByRole('radio', ['name' => 'HDD'])->click();
        expect($form->locator('input[name="storageType"]'))->toHaveValue('hdd');
    }

    public function testAClickOnTheLabelOfARadioShowsNoFocusRing(): void
    {
        $page = $this->visitComponent('radio-group', newBrowser: true);
        $region = $page->getByRole('region', ['name' => 'Labeling a radio group']);
        $hdd = $region->getByRole('radio', ['name' => 'HDD']);

        // The first click of the page, on the middle of the text of the label (not on the radio):
        // the radio gets the focus and shows no ring, as after a click on the radio itself.
        $point = $region->getByText('HDD', ['exact' => true])->evaluate(<<<'JS'
            label => {
                const text = [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '')
                const range = document.createRange()
                range.selectNodeContents(text)
                const rect = range.getBoundingClientRect()

                return [rect.x + rect.width / 2, rect.y + rect.height / 2]
            }
            JS);
        $page->mouse()->click($point[0], $point[1]);
        expect($hdd)->toHaveAttribute('aria-checked', 'true');
        expect($hdd)->toBeFocused();
        self::assertFalse($hdd->evaluate("el => el.matches(':focus-visible')"));
    }

    public function testAClickOnTheSiblingLabelOfANativeButtonRadioShowsNoFocusRing(): void
    {
        $page = $this->visitComponent('radio-group', newBrowser: true);
        $native = $page->getByRole('region', ['name' => 'Rendering as a native button']);
        $hdd = $native->getByRole('radio', ['name' => 'HDD']);

        // The first click of the page, on a `<label for>` the button.
        $native->locator('label[for="storage-type-hdd"]')->click();
        expect($hdd)->toHaveAttribute('aria-checked', 'true');
        expect($hdd)->toBeFocused();
        self::assertFalse($hdd->evaluate("el => el.matches(':focus-visible')"));
    }

    public function testToggleGroupPressesOneItem(): void
    {
        $page = $this->visitComponent('toggle-group');

        $left = $page->getByRole('button', ['name' => 'Align left']);
        $center = $page->getByRole('button', ['name' => 'Align center']);
        expect($left)->toHaveAttribute('aria-pressed', 'true');

        $center->click();
        expect($center)->toHaveAttribute('aria-pressed', 'true');
        expect($left)->toHaveAttribute('aria-pressed', 'false');

        $page->keyboard()->press('ArrowRight');
        expect($page->getByRole('button', ['name' => 'Align right']))->toBeFocused();
    }

    public function testToggleGroupMovesWithHomeAndEnd(): void
    {
        $page = $this->visitComponent('toggle-group');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        $hero->getByRole('button', ['name' => 'Align center'])->focus();
        $page->keyboard()->press('End');
        expect($hero->getByRole('button', ['name' => 'Align right']))->toBeFocused();
        $page->keyboard()->press('Home');
        expect($hero->getByRole('button', ['name' => 'Align left']))->toBeFocused();
    }

    public function testToggleGroupPressesMultipleItems(): void
    {
        $page = $this->visitComponent('toggle-group');
        $example = $page->getByRole('region', ['name' => 'Multiple']);

        $bold = $example->getByRole('button', ['name' => 'Bold']);
        $underline = $example->getByRole('button', ['name' => 'Underline']);
        expect($bold)->toHaveAttribute('aria-pressed', 'true');
        expect($example->getByRole('button', ['name' => 'Italic']))->toHaveAttribute('aria-pressed', 'true');

        $underline->click();
        expect($underline)->toHaveAttribute('aria-pressed', 'true');
        expect($bold)->toHaveAttribute('aria-pressed', 'true');
        $bold->click();
        expect($bold)->toHaveAttribute('aria-pressed', 'false');
    }

    public function testToolbarMovesTheFocusWithTheArrowKeys(): void
    {
        $page = $this->visitComponent('toolbar');
        $hero = $page->getByRole('region', ['name' => 'Demo']);

        expect($hero->getByRole('toolbar'))->toHaveAttribute('aria-orientation', 'horizontal');

        $hero->getByRole('button', ['name' => 'Format as currency'])->focus();
        $page->keyboard()->press('ArrowRight');
        expect($hero->getByRole('button', ['name' => 'Format as percent']))->toBeFocused();

        // Home and End do nothing in a toolbar, as in Base UI: only a toggle group has them.
        $page->keyboard()->press('End');
        expect($hero->getByRole('button', ['name' => 'Format as percent']))->toBeFocused();
        $page->keyboard()->press('Home');
        expect($hero->getByRole('button', ['name' => 'Format as percent']))->toBeFocused();
    }

    public function testTheSelectOfAToolbarIsAnItem(): void
    {
        $page = $this->visitComponent('toolbar');
        $hero = $page->getByRole('region', ['name' => 'Demo']);
        $trigger = $hero->locator('[data-slot="select-trigger"]');

        // The arrow keys go to the trigger of the select, and Enter opens it.
        $hero->getByRole('button', ['name' => 'Format as percent'])->focus();
        $page->keyboard()->press('ArrowRight');
        expect($trigger)->toBeFocused();
        expect($trigger)->toHaveAttribute('data-phem-toolbar-target', 'item');

        $page->keyboard()->press('Enter');
        $page->getByRole('option', ['name' => 'Arial'])->click();
        expect($trigger)->toHaveText('Arial');
    }

    public function testToolbarWithPopupsAndANumberField(): void
    {
        $page = $this->visitComponent('toolbar');

        // A menu trigger is an item of the toolbar: the arrow keys go to it, and Enter opens it.
        $menu = $page->getByRole('region', ['name' => 'Using with Menu']);
        $menu->getByRole('button', ['name' => 'Save'])->focus();
        $page->keyboard()->press('ArrowRight');
        $export = $menu->getByRole('button', ['name' => 'Export']);
        expect($export)->toBeFocused();
        expect($export)->toHaveAttribute('data-phem-toolbar-target', 'item');
        $page->keyboard()->press('Enter');
        expect($page->getByRole('menuitem', ['name' => 'PNG']))->toBeVisible();
        $page->keyboard()->press('Escape');

        // The tooltip triggers are items of the toolbar.
        $tooltip = $page->getByRole('region', ['name' => 'Using with Tooltip']);
        $tooltip->getByRole('button', ['name' => 'Bold'])->focus();
        $page->keyboard()->press('ArrowRight');
        expect($tooltip->getByRole('button', ['name' => 'Italic']))->toBeFocused();

        // The input of a number field is an item of the toolbar.
        $zoom = $page->getByRole('region', ['name' => 'Using with NumberField']);
        $zoom->getByRole('button', ['name' => 'Fit'])->focus();
        $page->keyboard()->press('ArrowRight');
        $input = $zoom->getByRole('textbox', ['name' => 'Zoom']);
        expect($input)->toBeFocused();
        $page->keyboard()->press('ArrowUp');
        expect($input)->toHaveValue('110');
    }

    public function testTogglesOfAToolbarWithTooltips(): void
    {
        $page = $this->visitComponent('toolbar');
        $demo = $page->getByRole('region', ['name' => 'Using toggles with Tooltip']);
        $popup = $page->locator('[data-phem-tooltip-target="popup"]:not([hidden])');
        $bold = $demo->getByRole('button', ['name' => 'Bold']);
        $italic = $demo->getByRole('button', ['name' => 'Italic']);

        // A toggle in a Tooltip is its trigger.
        $bold->hover();
        expect($popup)->toHaveText('Bold');

        // It stays a toggle of its group: the group has `multiple`.
        $bold->click();
        $italic->click();
        expect($bold)->toHaveAttribute('aria-pressed', 'true');
        expect($italic)->toHaveAttribute('aria-pressed', 'true');

        // The toggles and the button are items of the toolbar, and the focus opens their tooltips.
        $page->keyboard()->press('ArrowRight');
        $share = $demo->getByRole('button', ['name' => 'Share']);
        expect($share)->toBeFocused();
        expect($popup)->toHaveText('Share this document');
    }

    /** In Base UI, the toolbar moves the focus out of a toggle group in it. */
    public function testTheArrowKeysLeaveAToggleGroupInAToolbar(): void
    {
        $page = $this->visitComponent('toolbar');
        $page->getByRole('button', ['name' => 'Align right'])->focus();
        $page->keyboard()->press('ArrowRight');
        expect($page->getByRole('button', ['name' => 'Format as currency']))->toBeFocused();
    }

    public function testAvatarShowsTheFallbackText(): void
    {
        $page = $this->visitComponent('avatar');

        // The second avatar has no image.
        expect($page->getByRole('region', ['name' => 'Demo'])->getByText('LT', ['exact' => true])->last())->toBeVisible();
    }

    public function testAvatarShowsTheImageOrTheFallback(): void
    {
        $page = $this->visitComponent('avatar');
        $hero = $page->getByRole('region', ['name' => 'Demo']);
        $image = $hero->locator('[data-slot="avatar-image"]');
        $fallback = $hero->locator('[data-slot="avatar-fallback"]')->first();

        // The demo image is on another host: the routes give an image that loads and one that fails.
        $page->route('**/ui-base-avatar-ok.svg', static fn ($route) => $route->fulfill(['status' => 200, 'contentType' => 'image/svg+xml', 'body' => '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48"><rect width="48" height="48"/></svg>']));
        $page->route('**/ui-base-avatar-broken.svg', static fn ($route) => $route->abort());

        $image->evaluate('el => el.src = "/ui-base-avatar-ok.svg"');
        expect($image)->toBeVisible();
        expect($image)->not()->toHaveAttribute('data-loading', '');
        expect($fallback)->toBeHidden();

        // A broken image shows the fallback after its `delay` (600 ms) from the connection of the
        // controller, as in Base UI: a copy of the avatar connects again.
        $wait = $image->evaluate(<<<'JS'
            (el) => new Promise((resolve) => {
                const avatar = el.closest('[data-slot="avatar"]')
                const copy = avatar.cloneNode(true)
                copy.querySelector('[data-slot="avatar-image"]').src = '/ui-base-avatar-broken.svg'
                const fallback = copy.querySelector('[data-slot="avatar-fallback"]')
                fallback.hidden = true
                const start = performance.now()
                avatar.replaceWith(copy)
                const check = () => fallback.hidden ? requestAnimationFrame(check) : resolve(performance.now() - start)
                requestAnimationFrame(check)
            })
            JS);
        expect($image)->toHaveAttribute('data-error', '');
        expect($fallback)->toHaveText('LT');
        self::assertGreaterThanOrEqual(550, $wait);
    }
}
