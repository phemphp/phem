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

use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * `phem:modal`: a link opens its page in a modal over the page, with the URL of the link. The two
 * roots send their events to their own pages. Back closes the modal, and a reload shows the full
 * page.
 */
final class ModalRouteTest extends E2eTestCase
{
    public function testThePhotoOpensInAModalWithItsUrl(): void
    {
        $page = $this->openPhoto();

        self::assertStringEndsWith('/modal-photos/1', $page->url());
        self::assertSame('Photo 1', $page->title());
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();
        // The gallery stays under the modal.
        expect($page->getByRole('heading', ['name' => 'Gallery']))->toBeAttached();
        self::assertSame(1, $page->locator('h1#photo-title')->count());
    }

    public function testTheModalStaysInTheCenterUnderACssReset(): void
    {
        $page = $this->openPhoto();

        // The preflight of Tailwind sets margin: 0 on each element, also on the <dialog>, in a
        // cascade layer.
        $page->evaluate('() => document.head.insertAdjacentHTML("beforeend", "<style>@layer base { * { margin: 0 } }</style>")');

        $box = $this->modal($page)->evaluate(<<<'JS'
            (el) => {
                const box = el.getBoundingClientRect()
                return { left: box.left, right: innerWidth - box.right, top: box.top, bottom: innerHeight - box.bottom }
            }
            JS);

        self::assertGreaterThan(0, $box['left']);
        self::assertEqualsWithDelta($box['left'], $box['right'], 1);
        self::assertEqualsWithDelta($box['top'], $box['bottom'], 1);
    }

    public function testTheModalFadesOutAndGivesThePageBackAtOnce(): void
    {
        $page = $this->openPhoto();

        // A long close: the test sees the dialog while it fades.
        $page->evaluate('() => document.head.insertAdjacentHTML("beforeend", "<style>dialog[data-phem-modal-route] { transition-duration: 60s } dialog[data-phem-modal-route]::backdrop { transition-duration: 60s }</style>")');
        $page->keyboard()->press('Escape');

        // The page is the page again: the dialog fades, inert, and its elements have no id.
        expect($page->locator('dialog[data-phem-modal-route]:not([open])[inert]'))->toHaveCount(1);
        self::assertSame(0, $this->modal($page)->locator('[id]')->count());
        self::assertStringEndsWith('/modal-gallery', $page->url());
        self::assertSame('Gallery', $page->title());
        $page->locator('#star')->click();
        expect($page->locator('#stars'))->toHaveText('1');

        // The end of the transitions removes the dialog.
        $this->modal($page)->evaluate('(dialog) => dialog.getAnimations({ subtree: true }).forEach((animation) => animation.finish())');
        expect($this->modal($page))->toHaveCount(0);
    }

    public function testTheFadeOfTheModalGivesTheHeadOfTheDocumentBack(): void
    {
        $page = $this->visit('/modal-list');
        self::assertResponseIsSuccessful();
        self::assertSame('Phem e2e', $page->title());

        $page->locator('#photo-1')->click();
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();
        self::assertSame('Photo 1', $page->title());
        expect($page->locator('head meta[name=description]'))->toHaveAttribute('content', 'Photo 1');

        // A long close: the test sees the dialog while it fades.
        $page->evaluate('() => document.head.insertAdjacentHTML("beforeend", "<style>dialog[data-phem-modal-route] { transition-duration: 60s } dialog[data-phem-modal-route]::backdrop { transition-duration: 60s }</style>")');
        $page->keyboard()->press('Escape');

        // The `<Head>` tags of the fading dialog do not count: the title of the document wins.
        expect($page->locator('dialog[data-phem-modal-route][data-phem-modal-closing]'))->toHaveCount(1);
        $page->waitForURL('**/modal-list');
        self::assertSame('Phem e2e', $page->title());
        expect($page->locator('head meta[name=description]'))->toHaveCount(0);

        // The end of the fade keeps the head of the document.
        $this->modal($page)->evaluate('(dialog) => dialog.getAnimations({ subtree: true }).forEach((animation) => animation.finish())');
        expect($this->modal($page))->toHaveCount(0);
        self::assertSame('Phem e2e', $page->title());
        expect($page->locator('head meta[name=description]'))->toHaveCount(0);
    }

    public function testEachRootSendsItsEventsToItsPage(): void
    {
        $page = $this->openPhoto();

        $this->modal($page)->locator('#like')->click();
        expect($this->modal($page)->locator('#likes'))->toHaveText('1');

        // The gallery is inert under the modal: its event comes from a script.
        $page->evaluate('() => document.getElementById("star").click()');
        expect($page->locator('#stars'))->toHaveText('1');

        // Each morph changed only the component of its own root.
        expect($this->modal($page)->locator('#likes'))->toHaveText('1');
        self::assertStringEndsWith('/modal-photos/1', $page->url());
    }

    public function testBackClosesTheModal(): void
    {
        $page = $this->openPhoto();
        $page->evaluate('() => { document.getElementById("star").kept = true }');

        $page->goBack();

        expect($this->modal($page))->toHaveCount(0);
        // The gallery stays as it is: Turbo does not restore it from its snapshot.
        self::assertTrue($page->evaluate('() => document.getElementById("star").kept === true'));
        self::assertStringEndsWith('/modal-gallery', $page->url());
        self::assertSame('Gallery', $page->title());

        // The gallery sends its events to its URL again.
        $page->locator('#star')->click();
        expect($page->locator('#stars'))->toHaveText('1');

        // Forward opens the modal again.
        $page->goForward();
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();
    }

    public function testEscapeClosesTheModalAndGoesBack(): void
    {
        $page = $this->openPhoto();

        $page->keyboard()->press('Escape');

        expect($this->modal($page))->toHaveCount(0);
        $page->waitForURL('**/modal-gallery');
    }

    public function testALinkInTheModalReplacesThePhoto(): void
    {
        $page = $this->openPhoto();

        $this->modal($page)->locator('#next')->click();

        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 2']))->toBeVisible();
        $page->waitForURL('**/modal-photos/2');

        $page->goBack();
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();
        $page->waitForURL('**/modal-photos/1');
    }

    public function testEscapeAfterASecondPhotoGoesBackToTheGallery(): void
    {
        $page = $this->openPhoto();
        $this->modal($page)->locator('#next')->click();
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 2']))->toBeVisible();

        $page->keyboard()->press('Escape');

        expect($this->modal($page))->toHaveCount(0);
        $page->waitForURL('**/modal-gallery');
        self::assertSame('Gallery', $page->title());
    }

    public function testTheGuardOfThePageKeepsTheModalOnEscapeAndBack(): void
    {
        $page = $this->openPhoto();
        $this->modal($page)->locator('#caption')->fill('Sunset');
        // The answer of the question of the guard (`window.confirm()`). A real dialog takes time: a false
        // at once is a dialog that the browser blocked.
        $page->evaluate('() => { window.asked = []; window.confirm = (message) => { window.asked.push(message); const asked = performance.now(); while (performance.now() - asked < 60); return window.answer } }');
        $page->evaluate('() => { window.answer = false }');

        $page->keyboard()->press('Escape');
        expect($this->modal($page)->locator('#caption'))->toHaveValue('Sunset');
        self::assertStringEndsWith('/modal-photos/1', $page->url());

        $page->goBack();
        $page->waitForURL('**/modal-photos/1');
        expect($this->modal($page)->locator('#caption'))->toHaveValue('Sunset');
        self::assertSame(['Discard the caption?', 'Discard the caption?'], $page->evaluate('() => window.asked'));

        $page->evaluate('() => { window.answer = true }');
        $page->keyboard()->press('Escape');
        expect($this->modal($page))->toHaveCount(0);
        $page->waitForURL('**/modal-gallery');
    }

    public function testAReloadShowsTheFullPage(): void
    {
        $page = $this->openPhoto();

        $page->reload();

        expect($page->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();
        expect($this->modal($page))->toHaveCount(0);
        expect($page->getByRole('heading', ['name' => 'Gallery']))->toHaveCount(0);

        $page->locator('#like')->click();
        expect($page->locator('#likes'))->toHaveText('1');
    }

    public function testTheEventsOfAPageThatRendersLessInAModalKeepTheState(): void
    {
        $page = $this->openTask('board-'.bin2hex(random_bytes(4)));
        // The page renders no layout in the modal.
        expect($page->locator('#shell'))->toHaveCount(0);

        $this->modal($page)->locator('#title')->fill('Fix the logout');

        expect($this->modal($page)->locator('#title-preview'))->toHaveText('Fix the logout');
        expect($this->modal($page)->locator('#title'))->toHaveValue('Fix the logout');
    }

    public function testThePageUnderTheModalDoesNotShowTheToastOfAnEventOfTheModal(): void
    {
        $board = 'board-'.bin2hex(random_bytes(4));
        $mo = $this->openTask($board);
        $ana = $this->visitInNewBrowser('/modal-board/'.$board);
        $this->waitForStream($mo);
        $this->waitForStream($ana);

        $this->modal($mo)->locator('#save')->click();

        expect($mo->locator('#toasts [data-phem-toast]'))->toHaveCount(1);
        expect($mo->locator('#toasts [data-phem-toast]'))->toContainText('Saved');
        expect($ana->locator('#toasts [data-phem-toast]'))->toContainText('Mo edited PHEM-12: Fix the login');

        // The hub sends the ping to Mo after the push of the save: when the ping shows, Mo got the
        // push of the save too, and did not show it.
        $ana->locator('#ping')->click();
        expect($mo->locator('#toasts [data-phem-toast]'))->toHaveCount(2);
        expect($mo->locator('#toasts [data-phem-toast]')->first())->toContainText('Ping');
        expect($mo->locator('#toasts [data-phem-toast]')->last())->toContainText('Saved');
    }

    public function testARedirectToThePageUnderTheModalClosesTheModal(): void
    {
        $board = 'board-'.bin2hex(random_bytes(4));
        $page = $this->visit('/modal-board/'.$board.'?view=list');
        $page->locator('#ping')->click();
        expect($page->locator('#pings'))->toHaveText('1');
        $page->locator('#task')->click();
        expect($this->modal($page)->locator('#title'))->toBeVisible();

        $this->modal($page)->locator('#save-and-close')->click();

        // The modal closes, and the board keeps its state, its query and its history entry.
        expect($this->modal($page))->toHaveCount(0);
        self::assertStringEndsWith('/modal-board/'.$board.'?view=list', $page->url());
        expect($page->locator('#pings'))->toHaveText('1');
        expect($page->locator('#toasts [data-phem-toast]')->filter(['hasText' => 'Saved and closed']))->toHaveCount(1);
        self::assertSame(1, $page->evaluate('() => history.state?.phemModal ? 0 : 1'));
    }

    public function testARedirectToThePageUnderTheModalWithAnotherQueryVisitsIt(): void
    {
        $board = 'board-'.bin2hex(random_bytes(4));
        $page = $this->visit('/modal-board/'.$board.'?view=list');
        $page->locator('#ping')->click();
        expect($page->locator('#pings'))->toHaveText('1');
        $page->locator('#task')->click();
        expect($this->modal($page)->locator('#title'))->toBeVisible();

        $this->modal($page)->locator('#save-and-grid')->click();

        // A visit: the board renders again, with the query of the redirect.
        expect($page->locator('#pings'))->toHaveText('0');
        expect($this->modal($page))->toHaveCount(0);
        self::assertStringEndsWith('/modal-board/'.$board.'?view=grid', $page->url());
    }

    public function testAClickOnAToastAboveTheModalKeepsTheModalOpen(): void
    {
        $board = 'board-'.bin2hex(random_bytes(4));
        $page = $this->visit('/modal-board/'.$board);
        $page->locator('#ping')->click();
        $toast = $page->locator('#toasts [data-phem-toast]')->filter(['hasText' => 'Ping']);
        expect($toast)->toHaveCount(1);
        $page->locator('#task')->click();
        expect($this->modal($page)->locator('#title'))->toBeVisible();

        // The toast shows above the modal, and the dialog makes it inert: the click goes to the
        // backdrop under it.
        $this->waitForAnimations($toast);
        $box = $toast->boundingBox();
        $page->mouse()->click($box['x'] + $box['width'] / 2, $box['y'] + $box['height'] / 2);

        $page->locator('#title')->click();
        expect($this->modal($page))->toBeVisible();
        self::assertStringEndsWith('/modal-board/'.$board.'/task', $page->url());
    }

    public function testARedirectFromTheFullPageVisitsTheBoard(): void
    {
        $board = 'board-'.bin2hex(random_bytes(4));
        $page = $this->visit('/modal-board/'.$board.'/task');

        $page->locator('#save-and-close')->click();

        expect($page->locator('h1'))->toHaveText('Board');
        self::assertStringEndsWith('/modal-board/'.$board, $page->url());
        expect($page->locator('#toasts [data-phem-toast]'))->toContainText('Saved and closed');
    }

    private function openTask(string $board): PageInterface
    {
        $page = $this->visit('/modal-board/'.$board);
        self::assertResponseIsSuccessful();

        $page->locator('#task')->click();
        expect($this->modal($page)->locator('#title'))->toBeVisible();

        return $page;
    }

    private function openPhoto(): PageInterface
    {
        $page = $this->visit('/modal-gallery');
        self::assertResponseIsSuccessful();

        $page->locator('#photo-1')->click();
        expect($this->modal($page)->getByRole('heading', ['name' => 'Photo 1']))->toBeVisible();

        return $page;
    }

    private function modal(PageInterface $page): LocatorInterface
    {
        return $page->locator('dialog[data-phem-modal-route]');
    }
}
