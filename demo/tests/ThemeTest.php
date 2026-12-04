<?php

declare(strict_types=1);

namespace App\Tests;

use function Playwright\Testing\expect;

/**
 * The palette picker of the demo turns on its second theme (the shadcn theme of app.css). The
 * tests of the parts and the theme are in e2e/tests/BaseUi/ThemeTest.php.
 */
final class ThemeTest extends DemoTestCase
{
    /** The color of a token, as the browser computes it: `probe('--input')`. */
    private const string PROBE = <<<'JS'
        (value) => {
            const el = document.createElement('div')
            el.style.backgroundColor = value.startsWith('--') ? `var(${value})` : value
            document.body.append(el)
            const color = getComputedStyle(el).backgroundColor
            el.remove()

            return color
        }
        JS;

    /**
     * The palette picker of the sidebar turns on the second theme. The choice stays after a
     * reload: `palette_script()` gives `<html>` the stored palette, and the picker shows it.
     */
    public function testThePalettePickerChangesTheTheme(): void
    {
        $page = $this->visitComponent('button');
        $html = $page->locator('html');
        $picker = $page->getByRole('combobox', ['name' => 'Theme']);
        $base = $page->evaluate(self::PROBE, '--input');

        expect($html)->toHaveAttribute('data-palette', 'base');

        $picker->selectOption('shadcn');

        expect($html)->toHaveAttribute('data-palette', 'shadcn');
        self::assertNotSame($base, $page->evaluate(self::PROBE, '--input'));

        $page->reload();

        expect($html)->toHaveAttribute('data-palette', 'shadcn');
        expect($picker)->toHaveValue('shadcn');

        $picker->selectOption('base');

        expect($html)->toHaveAttribute('data-palette', 'base');
        self::assertSame($base, $page->evaluate(self::PROBE, '--input'));
    }
}
