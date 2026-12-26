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

use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

final class CodeBlockTest extends BaseUiTestCase
{
    /** The text that the browser copies: the clipboard of the page is a variable. */
    private const string CLIPBOARD = <<<'JS'
        () => {
            window.copied = null
            Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async (text) => { window.copied = text } } })
        }
        JS;

    public function testTheButtonCopiesTheCodeOfItsBlock(): void
    {
        $page = $this->visitCodeBlock();
        $region = $page->getByRole('region', ['name' => 'Demo']);

        $region->getByRole('button', ['name' => 'Copy'])->click();
        expect($region->getByRole('status'))->toHaveText('Copied');
        self::assertSame(<<<'PHP'
            #[Route('/orders/{id}')]
            public function show(Order $order): Response
            {
                // The total has the taxes.
                return $this->json([
                    'id' => $order->id,
                    'total' => $order->total(),
                ]);
            }
            PHP, $page->evaluate('window.copied'));

        // The check mark replaces the icon, then the icon comes back.
        expect($region->locator('button svg')->first())->toBeHidden();
        expect($region->locator('button svg')->last())->toBeVisible();
        expect($region->getByRole('status'))->toHaveText('');
        expect($region->locator('button svg')->first())->toBeVisible();
    }

    public function testACopyHasNoNumberAndNoSign(): void
    {
        $page = $this->visitCodeBlock();
        $lines = $page->getByRole('region', ['name' => 'Line numbers'])->locator('[data-slot="code-block-content"]');
        $diff = $page->getByRole('region', ['name' => 'Diff'])->locator('[data-slot="code-block-content"]');
        $own = $page->getByRole('region', ['name' => 'Lines', 'exact' => true])->locator('[data-slot="code-block-content"]');

        self::assertSame("export function total(lines) {\n  return lines.reduce((sum, line) => {\n    return sum + line.price * line.quantity\n  }, 0)\n}", self::selected($lines));
        self::assertSame("public function total(): int\n{\n    return \$this->price;\n    return \$this->price * \$this->quantity;\n}", self::selected($diff));
        self::assertSame("GET /orders/42\n\nHTTP/1.1 200 OK", self::selected($own));
    }

    public function testTheFloatingActionsShowWithThePointerOrTheFocus(): void
    {
        $page = $this->visitCodeBlock();
        $region = $page->getByRole('region', ['name' => 'Floating actions']);
        $actions = $region->locator('[data-slot="code-block-actions"]');

        expect($actions)->toHaveCSS('opacity', '0');
        $region->locator('[data-slot="code-block"]')->hover();
        expect($actions)->toHaveCSS('opacity', '1');

        $page->mouse()->move(0, 0);
        expect($actions)->toHaveCSS('opacity', '0');
        $region->locator('[data-slot="code-block-content"]')->focus();
        expect($actions)->toHaveCSS('opacity', '1');

        // The button has its own text.
        $region->getByRole('button', ['name' => 'Copy'])->press('Enter');
        expect($region->getByRole('status'))->toHaveText('Copied');
        self::assertSame('composer require phem/phem', $page->evaluate('window.copied'));
    }

    public function testAnEventChangesTheWrap(): void
    {
        $page = $this->visitCodeBlock();
        $region = $page->getByRole('region', ['name' => 'Wrap']);
        $content = $region->locator('[data-slot="code-block-content"]');
        $button = $region->getByRole('button', ['name' => 'Wrap']);

        expect($button)->toHaveAttribute('aria-pressed', 'true');
        self::assertFalse($content->evaluate('(el) => el.scrollWidth > el.clientWidth'));

        $button->click();
        expect($button)->toHaveAttribute('aria-pressed', 'false');
        self::assertTrue($content->evaluate('(el) => el.scrollWidth > el.clientWidth'));

        // The keyboard scrolls the long line.
        $content->focus();
        $page->keyboard()->press('ArrowRight');
        $page->waitForFunction('() => document.activeElement.scrollLeft > 0');
    }

    public function testAButtonShowsTheFullCode(): void
    {
        $page = $this->visitCodeBlock();
        $region = $page->getByRole('region', ['name' => 'Show more']);
        $content = $region->locator('[data-slot="code-block-content"]');

        self::assertTrue($content->evaluate('(el) => el.scrollHeight > el.clientHeight'));
        $region->getByRole('button', ['name' => 'Show more'])->click();
        expect($region->getByRole('button', ['name' => 'Show less']))->toHaveAttribute('aria-expanded', 'true');
        self::assertFalse($content->evaluate('(el) => el.scrollHeight > el.clientHeight'));
    }

    private function visitCodeBlock(): PageInterface
    {
        $page = $this->visitComponent('code-block', newBrowser: true);
        $page->evaluate(self::CLIPBOARD);

        return $page;
    }

    /** The text of a selection of the full code, with no line break at its end. */
    private static function selected(LocatorInterface $content): string
    {
        return rtrim($content->evaluate('(el) => { getSelection().selectAllChildren(el); return String(getSelection()) }'), "\n");
    }
}
