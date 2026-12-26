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

final class ResizableTest extends BaseUiTestCase
{
    public function testADragResizesTheGroupOfItsHandleOnly(): void
    {
        $page = $this->visitComponent('resizable');
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $one = $demo->getByRole('separator', ['name' => 'Resize One']);
        $two = $demo->getByRole('separator', ['name' => 'Resize Two']);

        expect($one)->toHaveAttribute('aria-valuenow', '50');
        expect($two)->toHaveAttribute('aria-valuenow', '25');
        expect($two)->toHaveAttribute('aria-orientation', 'horizontal');

        // The group has 448 px, with its borders and its handle.
        $this->drag($page, $one, 89, 0);
        expect($one)->toHaveAttribute('aria-valuenow', '70');
        expect($two)->toHaveAttribute('aria-valuenow', '25');

        $this->drag($page, $two, 0, 500);
        expect($two)->toHaveAttribute('aria-valuenow', '100');
        expect($one)->toHaveAttribute('aria-valuenow', '70');
        self::assertSame('', $page->evaluate('String(getSelection())'));

        // The first sizes.
        $one->dblclick();
        expect($one)->toHaveAttribute('aria-valuenow', '50');
    }

    public function testTheKeysStopAtTheLimits(): void
    {
        $page = $this->visitComponent('resizable');
        $region = $page->getByRole('region', ['name' => 'Limits']);
        $handle = $region->getByRole('separator');
        $panel = $region->locator('[data-slot="resizable-panel"]')->first();

        self::assertEqualsWithDelta(160, $panel->boundingBox()['width'], 0.5);

        $handle->focus();
        $page->keyboard()->press('Home');
        self::assertEqualsWithDelta(120, $panel->boundingBox()['width'], 0.5);
        $page->keyboard()->press('End');
        expect($handle)->toHaveAttribute('aria-valuenow', '50');
        $page->keyboard()->press('ArrowRight');
        expect($handle)->toHaveAttribute('aria-valuenow', '50');
        $page->keyboard()->press('ArrowLeft');
        expect($handle)->toHaveAttribute('aria-valuenow', '45');
    }

    public function testAPanelCollapsesToItsIcons(): void
    {
        $page = $this->visitComponent('resizable');
        $region = $page->getByRole('region', ['name' => 'Collapse']);
        $handle = $region->getByRole('separator');
        $panel = $region->locator('[data-slot="resizable-panel"]')->first();

        $handle->focus();
        $page->keyboard()->press('Enter');
        expect($panel)->toHaveAttribute('data-collapsed', '');
        self::assertEqualsWithDelta(48, $panel->boundingBox()['width'], 0.5);

        $page->keyboard()->press('Enter');
        expect($panel)->not()->toHaveAttribute('data-collapsed', '');
        expect($handle)->toHaveAttribute('aria-valuenow', '30');

        $this->drag($page, $handle, -300, 0);
        expect($panel)->toHaveAttribute('data-collapsed', '');
    }

    public function testTheNextPageHasTheSizes(): void
    {
        $page = $this->visitInNewBrowser('/resizable/one');
        $this->waitForControllers($page);
        $handle = $page->getByRole('separator', ['name' => 'Resize the list']);

        expect($handle)->toHaveAttribute('aria-valuenow', '25');
        $this->drag($page, $handle, 120, 0);
        expect($handle)->toHaveAttribute('aria-valuenow', '40');

        $page->getByRole('link', ['name' => 'Two'])->click();
        expect($page->getByRole('heading', ['name' => 'Two']))->toBeVisible();
        expect($handle)->toHaveAttribute('aria-valuenow', '40');

        // The server render has them: the panel does not move on load.
        $html = $page->evaluate('fetch(location.href).then((response) => response.text())');
        self::assertMatchesRegularExpression('/id="list"[^>]* style="flex: 0 1 (39\.9|40)[\d.]*%/', $html);

        $page->goBack();
        expect($page->getByRole('link', ['name' => 'Two']))->toBeVisible();
        expect($handle)->toHaveAttribute('aria-valuenow', '40');
    }

    public function testTheMorphKeepsTheSizesOfTheUser(): void
    {
        $page = $this->visitInNewBrowser('/resizable/one');
        $this->waitForControllers($page);
        $list = $page->getByRole('separator', ['name' => 'Resize the list']);
        $message = $page->getByRole('separator', ['name' => 'Resize the message']);

        $this->drag($page, $list, 200, 0);
        expect($list)->toHaveAttribute('aria-valuenow', '50');

        $page->getByRole('button', ['name' => 'Count 0'])->click();
        expect($page->getByRole('button', ['name' => 'Count 1']))->toBeVisible();
        expect($list)->toHaveAttribute('aria-valuenow', '50');

        // A new panel takes its part of the two others.
        $page->getByRole('button', ['name' => 'Details'])->click();
        expect($message)->toHaveAttribute('aria-valuenow', '40');
        expect($list)->toHaveAttribute('aria-valuenow', '40');

        $page->getByRole('button', ['name' => 'Details'])->click();
        expect($message)->toHaveCount(0);
        expect($list)->toHaveAttribute('aria-valuenow', '50');

        // A new `defaultSize` of the server wins.
        $page->getByRole('button', ['name' => 'Widen'])->click();
        expect($list)->toHaveAttribute('aria-valuenow', '60');
        self::assertSame('60', $list->getAttribute('aria-valuenow'));
    }

    public function testADragFollowsThePointerInARightToLeftPage(): void
    {
        $page = $this->visitComponent('resizable', newBrowser: true);
        $page->evaluate("document.documentElement.dir = 'rtl'");
        $one = $page->getByRole('region', ['name' => 'Demo'])->getByRole('separator', ['name' => 'Resize One']);

        $this->drag($page, $one, -89, 0);
        expect($one)->toHaveAttribute('aria-valuenow', '70');
        $page->keyboard()->press('ArrowRight');
        expect($one)->toHaveAttribute('aria-valuenow', '65');
    }

    /** Presses the line out of its middle: another handle can start at a quarter or at the middle. */
    private function drag(PageInterface $page, LocatorInterface $handle, int $x, int $y): void
    {
        $handle->scrollIntoViewIfNeeded();
        $box = $handle->boundingBox();
        $startX = $box['x'] + ($box['width'] > 8 ? $box['width'] * 0.6 : $box['width'] / 2);
        $startY = $box['y'] + ($box['height'] > 8 ? $box['height'] * 0.6 : $box['height'] / 2);

        $page->mouse()->move($startX, $startY);
        $page->mouse()->down();
        $page->mouse()->move($startX + $x, $startY + $y, ['steps' => 4]);
        $page->mouse()->up();
    }
}
