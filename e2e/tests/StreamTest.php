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
 * A #[Streamed] handler: the browser reads the `text/event-stream` answer, puts each chunk in its
 * `phem:stream` element, then morphs with the answer. The kernel of the tests gives the browser
 * the whole body at once, so the page records what the element shows at each `phem:chunk`.
 */
final class StreamTest extends E2eTestCase
{
    public function testTheChunksGoToTheTargetThenTheAnswerMorphs(): void
    {
        $page = $this->visit('/stream');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.seen = []; addEventListener("phem:chunk", (e) => window.seen.push([e.detail.target, e.target.innerHTML, e.target.getAttribute("aria-busy")])) }');
        $page->evaluate('() => { window.done = []; addEventListener("phem:done", (e) => window.done.push(e.detail.ok)) }');

        $page->locator('#ask')->click();
        $page->waitForFunction('() => window.done.length === 1');

        self::assertSame([
            ['answer', '<i>Ask me</i>Marie ', 'true'],
            ['answer', '<i>Ask me</i>Marie Curie ', 'true'],
            ['answer', '<i>Ask me</i>Marie Curie was a ', 'true'],
            ['answer', '<i>Ask me</i>Marie Curie was a physicist', 'true'],
            ['log', '<li>27 <b>characters</b></li>', 'true'],
        ], $page->evaluate('() => window.seen'));
        self::assertSame([true], $page->evaluate('() => window.done'));
        // The morph renders the targets again: the answer is in the state.
        expect($page->locator('ol li'))->toHaveText('Marie Curie was a physicist');
        expect($page->locator('#answer'))->toHaveText('Ask me');
        expect($page->locator('#answer'))->not()->toHaveAttribute('aria-busy', 'true');
        expect($page->locator('#log li'))->toHaveCount(0);
        expect($page->locator('#stop'))->toBeHidden();
    }

    public function testTheMorphShowsTheServerRenderOfAComponentWithNoChange(): void
    {
        $page = $this->visit('/stream');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.seen = []; addEventListener("phem:chunk", (e) => window.seen.push(e.target.innerHTML)) }');
        $page->evaluate('() => { window.done = []; addEventListener("phem:done", (e) => window.done.push(e.detail.ok)) }');

        $page->locator('#rows')->click();
        $page->waitForFunction('() => window.done.length === 1');

        self::assertSame(['<li>SKU-1</li>'], $page->evaluate('() => window.seen'));
        self::assertSame([true], $page->evaluate('() => window.done'));
        expect($page->locator('#log li'))->toHaveCount(0);
    }

    public function testTheChunksGoToTheChildrenOfOtherComponents(): void
    {
        $page = $this->visit('/stream');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.seen = {}; addEventListener("phem:chunk", (e) => { for (const id of ["one", "two"]) window.seen[id] = document.getElementById(id).textContent }) }');
        $page->evaluate('() => { window.done = []; addEventListener("phem:done", (e) => window.done.push(e.detail.ok)) }');

        $page->locator('#framed')->click();
        $page->waitForFunction('() => window.done.length === 1');

        self::assertSame(['one' => 'Marie Curie1867', 'two' => 'Marie Curie'], $page->evaluate('() => window.seen'));
        self::assertSame([true], $page->evaluate('() => window.done'));
        // The morph shows the server render of the children again.
        self::assertSame(['', ''], $page->evaluate('() => ["one", "two"].map((id) => document.getElementById(id).innerHTML)'));
        expect($page->locator('#one'))->not()->toHaveAttribute('aria-busy', 'true');
    }

    public function testAPageStreamsToItsOwnElement(): void
    {
        $page = $this->visit('/stream');
        self::assertResponseIsSuccessful();
        $page->evaluate('() => { window.seen = []; addEventListener("phem:chunk", (e) => window.seen.push(e.target.textContent)) }');
        $page->evaluate('() => { window.done = []; addEventListener("phem:done", (e) => window.done.push(e.detail.ok)) }');

        $page->locator('#greet')->click();
        $page->waitForFunction('() => window.done.length === 1');

        self::assertSame(['Hello'], $page->evaluate('() => window.seen'));
        self::assertSame([true], $page->evaluate('() => window.done'));
        self::assertSame('', $page->evaluate('() => document.getElementById("greeting").innerHTML'));
    }

    public function testAnErrorAfterAChunkPutsTheOldContentBack(): void
    {
        $page = $this->visit('/stream');
        self::assertResponseIsSuccessful();
        $page->evaluate("() => { window.failures = []; addEventListener('phem:error', (e) => window.failures.push(e.detail.status)) }");
        $page->evaluate('() => { window.seen = []; addEventListener("phem:chunk", (e) => window.seen.push(e.target.textContent)) }');

        $page->locator('#fail')->click();

        expect($page->locator('.phem-error'))->toHaveExactText('Something went wrong. Please try again.');
        self::assertSame([403], $page->evaluate('() => window.failures'));
        self::assertSame(['Ask meMarie'], $page->evaluate('() => window.seen'));
        self::assertSame('<i>Ask me</i>', $page->evaluate('() => document.getElementById("answer").innerHTML'));
        expect($page->locator('#answer'))->not()->toHaveAttribute('aria-busy', 'true');
    }
}
