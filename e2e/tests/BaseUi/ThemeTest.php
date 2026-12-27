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

use Playwright\Page\PageInterface;

/**
 * The parts follow the theme. `<html data-palette="shadcn">` turns on the second theme of
 * assets/styles/base-ui.css (the shadcn theme of docs/ui.md): each part then takes its colors, its
 * radius and its height.
 */
final class ThemeTest extends BaseUiTestCase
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

    /** The tokens of the colors of the theme. */
    private const array TOKENS = [
        '--background', '--foreground', '--popover', '--popover-foreground', '--primary', '--primary-foreground',
        '--muted', '--muted-foreground', '--accent', '--accent-foreground', '--destructive', '--border', '--input',
        '--ring', '--highlight', '--highlight-foreground', '--separator', '--overlay', '--drawer-overlay',
        '--link', '--match', '--disabled-foreground', '--disabled-border', '--secondary', '--secondary-foreground',
        '--card', '--card-foreground', '--chart-1', '--chart-2', '--chart-3', '--chart-4', '--chart-5', '--chart-6',
        '--chart-7', '--chart-8',
    ];

    /**
     * The background and the border colors of each part in the previews that are not a color of
     * the theme. A part with a fixed color class of its example (`border-neutral-950`) does not
     * count: the example sets it, not the package.
     */
    private const string OUTSIDE = <<<'JS'
        (allowed) => {
            const fixed = /(^|\s)([^\s:]+:)*(bg|border(-[xytrblse])?|text|fill|stroke|outline)-(black|white|\[#|(slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-)/

            return [...document.querySelectorAll('main section [data-slot]')]
                .filter((el) => !fixed.test(el.getAttribute('class') ?? ''))
                .flatMap((el) => {
                    const style = getComputedStyle(el)
                    const colors = [['background', style.backgroundColor]]
                    for (const side of ['Top', 'Right', 'Bottom', 'Left']) {
                        if ('0px' !== style[`border${side}Width`] && 'none' !== style[`border${side}Style`]) {
                            colors.push([`border-${side.toLowerCase()}`, style[`border${side}Color`]])
                        }
                    }

                    return colors
                        .filter(([, color]) => !allowed.includes(color))
                        .map(([property, color]) => `${el.dataset.slot} ${property}: ${color}`)
                })
        }
        JS;

    public function testTheSecondThemeChangesTheTokens(): void
    {
        $page = $this->visitComponent('button');
        $base = $page->evaluate(self::PROBE, '--input');

        self::palette($page, 'shadcn');

        self::assertNotSame($base, $page->evaluate(self::PROBE, '--input'));
    }

    public function testAButtonFollowsTheTheme(): void
    {
        $page = $this->visitComponent('button');
        $button = $page->locator('main section [data-slot="button"]')->first();

        foreach (['light', 'dark'] as $theme) {
            self::palette($page, 'shadcn');
            $page->evaluate('(theme) => document.documentElement.dataset.theme = theme', $theme);

            $style = $button->evaluate('el => [getComputedStyle(el).backgroundColor, getComputedStyle(el).borderTopColor, getComputedStyle(el).borderTopLeftRadius, el.offsetHeight]');

            self::assertSame([$page->evaluate(self::PROBE, '--background'), $page->evaluate(self::PROBE, '--input'), '8px', 36], $style, $theme);
        }
    }

    /**
     * A test palette gives each token a color of its own hue. A fixed color of a part (an ink that
     * is equal to `--foreground` in a theme) is then never equal to a color of the theme.
     */
    public function testEachPartFollowsTheTheme(): void
    {
        $step = intdiv(360, \count(self::TOKENS));

        $rules = [];
        foreach (self::TOKENS as $index => $token) {
            $rules[] = \sprintf('%s: oklch(0.6 0.15 %d);', $token, 10 + $index * $step);
        }

        $css = ':root[data-palette="test"] { '.implode(' ', $rules).' }';

        $outside = [];
        foreach (self::families() as $slug) {
            $page = $this->visitComponent($slug);
            $page->evaluate('(css) => document.head.append(Object.assign(document.createElement("style"), { textContent: css }))', $css);
            self::palette($page, 'test');

            foreach ($page->evaluate(self::OUTSIDE, self::allowed($page)) as $color) {
                $outside[] = $slug.': '.$color;
            }
        }

        self::assertSame([], array_values(array_unique($outside)), 'These parts have a color that is not a color of the theme.');
    }

    /** Turns on a palette. The transitions stop, so the parts have their colors at once. */
    private static function palette(PageInterface $page, string $palette): void
    {
        $page->evaluate(<<<'JS'
            (palette) => {
                if (!document.getElementById('no-transitions')) {
                    const style = document.createElement('style')
                    style.id = 'no-transitions'
                    style.textContent = '*, *::before, *::after, ::backdrop { transition: none !important; }'
                    document.head.append(style)
                }

                document.documentElement.dataset.palette = palette
            }
            JS, $palette);
    }

    /**
     * The colors of the theme on the page, and transparent. `--accent-active` is a mix of
     * `--accent` and `--foreground`, and the defaults of `--sidebar` and `--sidebar-accent` are mixes
     * of `--background` and `--foreground`. A destructive badge has 10% of `--destructive`
     * (`bg-destructive/10`), the footer of a card has 50% of `--muted` (`bg-muted/50`), and a tinted
     * bubble has 10% of `--primary` (`bg-primary/10`).
     *
     * @return list<string>
     */
    private static function allowed(PageInterface $page): array
    {
        $colors = [
            'rgba(0, 0, 0, 0)',
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--accent), var(--foreground) 10%)'),
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--background), var(--foreground) 3%)'),
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--background), var(--foreground) 9%)'),
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--destructive) 10%, transparent)'),
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--muted) 50%, transparent)'),
            $page->evaluate(self::PROBE, 'color-mix(in oklab, var(--primary) 10%, transparent)'),
        ];

        foreach (self::TOKENS as $token) {
            $colors[] = $page->evaluate(self::PROBE, $token);
        }

        return array_values(array_unique($colors));
    }
}
