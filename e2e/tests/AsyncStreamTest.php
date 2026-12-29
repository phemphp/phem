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

use App\Database;
use App\Guestbook;
use Playwright\Page\PageInterface;

use function Playwright\Testing\expect;

/**
 * An #[Async, Streamed] handler: the user can use the page while its answer comes in.
 */
final class AsyncStreamTest extends E2eTestCase
{
    /**
     * The real server of the e2e app (see public/index.php): the kernel client takes one request
     * at a time, and gives the browser the whole stream at once.
     */
    private const URL = 'http://localhost:8001';

    private string $room = '';

    public function testThePageTakesTheOtherEventsWhileTheAnswerStreams(): void
    {
        $page = $this->openChat();
        $this->ask($page, 'Who was Marie Curie?');
        expect($page->locator('#stop'))->toBeVisible();

        $this->says('Marie ');
        $this->says('Curie ');
        expect($page->locator('#answer'))->toHaveText('Marie Curie');

        // The user selects the text, writes the next question and clicks: each click renders the
        // component, and the second one adds an element before the text.
        $page->evaluate('() => { window.answer = document.getElementById("answer"); getSelection().selectAllChildren(window.answer) }');
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        self::assertSame('Marie Curie', $page->evaluate('() => getSelection().toString().trim()'));
        $page->locator('#question')->fill('And Pierre?');
        $page->locator('#like')->click();
        expect($page->locator('#thanks'))->toBeVisible();

        expect($page->locator('#answer'))->toHaveText('Marie Curie');
        self::assertTrue($page->evaluate('() => document.getElementById("answer") === window.answer'));
        expect($page->locator('#answer'))->toHaveAttribute('aria-busy', 'true');

        // The message takes the place of the text in one step.
        $page->evaluate(<<<'JS'
            () => {
                window.seen = new Set()
                new MutationObserver(() => window.seen.add(`${document.getElementById("answer").textContent}|${document.querySelectorAll("li").length}`))
                    .observe(document.body, { childList: true, subtree: true, characterData: true })
            }
            JS);
        $this->says('was a physicist.');

        expect($page->locator('li'))->toHaveCount(2);
        expect($page->locator('li')->nth(1))->toHaveText('Who was Marie Curie? Marie Curie was a physicist.');
        expect($page->locator('#answer'))->toBeEmpty();
        expect($page->locator('#answer'))->not()->toHaveAttribute('aria-busy', 'true');
        expect($page->locator('#stop'))->toBeHidden();
        expect($page->locator('#question'))->toHaveValue('And Pierre?');
        expect($page->locator('#like'))->toHaveText('2 likes');
        self::assertSame(['Marie Curie was a physicist.|1', '|2'], $page->evaluate('() => [...window.seen]'));
    }

    public function testTheTextGoesOnWhileItsPanelIsClosed(): void
    {
        $page = $this->openChat();
        $this->ask($page, 'Who?');
        $this->says('Marie ');
        expect($page->locator('#answer'))->toHaveText('Marie');

        $page->locator('#toggle')->click();
        expect($page->locator('#answer'))->toHaveCount(0);
        $page->evaluate('() => { window.chunks = 0; const { append } = Element.prototype; Element.prototype.append = function (...nodes) { window.chunks++; return append.apply(this, nodes) } }');
        $this->says('Curie');
        $page->waitForFunction('() => window.chunks > 0');

        $page->locator('#toggle')->click();
        expect($page->locator('#answer'))->toHaveText('Marie Curie');

        $this->says('.');
        expect($page->locator('li')->nth(1))->toHaveText('Who? Marie Curie.');
        expect($page->locator('#answer'))->toBeEmpty();
    }

    public function testTheStopButtonStopsTheAnswerOnly(): void
    {
        $page = $this->openChat();
        $this->ask($page, 'Who?');
        $this->says('Marie ');
        expect($page->locator('#answer'))->toHaveText('Marie');

        $page->locator('#stop')->click();

        expect($page->locator('#answer'))->toBeEmpty();
        expect($page->locator('#stop'))->toBeHidden();
        expect($page->locator('li'))->toHaveText('You: Who?');
        expect($page->locator('.phem-error'))->toHaveCount(0);

        // The handler stops at its next chunk.
        $this->says('Curie ');
        for ($i = 0; $i < 200 && [] === $this->guestbook()->entries($this->room.'-stopped'); ++$i) {
            // The server can take a chunk more to see that the browser left.
            $this->says('was ');
            usleep(20_000);
        }

        self::assertSame('Who?', $this->guestbook()->entries($this->room.'-stopped')[0]['text'] ?? null);
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        expect($page->locator('#answer'))->toBeEmpty();
    }

    public function testTheAnswerUsesTheSessionAndTheOtherEventsDoNotWait(): void
    {
        $page = $this->openChat('session');
        $page->locator('#ask')->click();
        expect($page->locator('#answer'))->toHaveText('Hello Ada');

        // They write in the session while the answer streams.
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('1 likes');
        $page->locator('#like')->click();
        expect($page->locator('#like'))->toHaveText('2 likes');
        expect($page->locator('#answer'))->toHaveText('Hello Ada');

        $this->says('.');
        expect($page->locator('#message'))->toHaveText('Ada has 2 likes');
        expect($page->locator('.phem-error'))->toHaveCount(0);
    }

    private function openChat(string $path = 'chat'): PageInterface
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);

        $this->room = 'chat-'.bin2hex(random_bytes(4));
        $page = $this->track($context->newPage());
        $page->goto(self::URL.'/async/'.$path.'/'.$this->room);

        return $page;
    }

    private function ask(PageInterface $page, string $question): void
    {
        $page->locator('#question')->fill($question);
        $page->locator('#ask')->click();
        expect($page->locator('li')->first())->toHaveText('You: '.$question);
    }

    /**
     * The next words of the answer.
     */
    private function says(string $text): void
    {
        $this->guestbook()->add($this->room, $text);
    }

    private function guestbook(): Guestbook
    {
        return new Guestbook(new Database(\dirname(__DIR__).'/var/e2e.sqlite'));
    }
}
