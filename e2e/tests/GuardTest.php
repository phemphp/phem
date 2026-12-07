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

use function Playwright\Testing\expect;

/**
 * A `data-phem-guard` that the server marks unsaved (see GuardDraftPage.phem): it asks before the
 * page leaves when the server has the values, but they are not saved.
 */
final class GuardTest extends E2eTestCase
{
    public function testAnUnsavedGuardAsksWithNoDirtyField(): void
    {
        $page = $this->visit('/guard/draft');
        self::assertResponseIsSuccessful();
        expect($page->locator('form'))->toHaveAttribute('data-phem-guard-unsaved', 'false');
        // The answer of the question of the guard (`window.confirm()`).
        $page->evaluate('() => { window.asked = []; window.answer = false; window.confirm = (message) => { window.asked.push(message); return window.answer } }');

        $page->locator('#draft')->fill('Second');

        // The server got the value: the field is not dirty, but the draft is not saved.
        expect($page->locator('#status'))->toHaveText('Changes not saved');
        expect($page->locator('#draft'))->not()->toHaveClass('/phem-dirty/');
        expect($page->locator('form'))->toHaveAttribute('data-phem-guard-unsaved', 'true');

        $page->locator('#away')->click();
        $page->waitForFunction('() => window.asked.length === 1');
        self::assertSame(['Discard the draft?'], $page->evaluate('() => window.asked'));
        self::assertStringEndsWith('/guard/draft', $page->url());

        // Saved: the page leaves with no question.
        $page->locator('#save')->click();
        expect($page->locator('#status'))->toHaveText('Saved');
        expect($page->locator('form'))->toHaveAttribute('data-phem-guard-unsaved', 'false');
        $page->locator('#away')->click();
        $page->waitForURL('**/counter');
        self::assertSame(['Discard the draft?'], $page->evaluate('() => window.asked'));
    }
}
