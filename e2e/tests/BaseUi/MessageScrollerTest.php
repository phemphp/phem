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

/**
 * The scroll of a conversation. The place of a message is its distance from the top of the viewport.
 */
final class MessageScrollerTest extends BaseUiTestCase
{
    /** Resolves when the scroll position is the same for some frames: a smooth scroll ended. */
    private const string STOPPED = <<<'JS'
        async (el) => {
            for (let last = null, same = 0; same < 5; last = el.scrollTop) {
                await new Promise((resolve) => requestAnimationFrame(resolve))
                same = el.scrollTop === last ? same + 1 : 0
            }
        }
        JS;

    public function testItOpensAtTheEndAndTheButtonGoesBackThere(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $viewport = self::viewport($demo);
        $button = $demo->locator('[data-slot="message-scroller-button"]');

        self::assertTrue(self::atEnd($viewport));
        expect($button)->toHaveAttribute('inert', '');

        // The keyboard scrolls the messages.
        $viewport->focus();
        $page->keyboard()->press('Home');
        expect($button)->toHaveAttribute('data-visible', '');

        // The button goes away with the focus: the messages get it.
        $button->focus();
        $page->keyboard()->press('Enter');
        expect($button)->toHaveAttribute('inert', '');
        $viewport->evaluate(self::STOPPED);
        self::assertTrue(self::atEnd($viewport));
        self::assertTrue($viewport->evaluate('(el) => el === document.activeElement'));
    }

    public function testANewQuestionGoesToTheTop(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Send a message']);
        $viewport = self::viewport($demo);

        $demo->getByRole('textbox', ['name' => 'Question'])->fill('And with noodles?');
        $demo->getByRole('button', ['name' => 'Send'])->click();

        $question = $demo->locator('[data-slot="message-scroller-item"]')->nth(2);
        expect($question)->toHaveText('And with noodles?');
        self::assertEqualsWithDelta(64, self::place($viewport, $question), 1);
        expect($demo->locator('[data-slot="message-scroller-button"]'))->toHaveAttribute('inert', '');
    }

    /**
     * On the real server: the kernel client gets all the parts of an answer at the same time.
     */
    public function testAStreamedAnswerStaysInView(): void
    {
        $context = static::createPlaywrightClient()->context();
        self::assertNotNull($context);
        $page = $this->track($context->newPage());
        $page->goto('http://localhost:8001/base-ui/message-scroller');
        $this->waitForControllers($page);
        $demo = $page->getByRole('region', ['name' => 'Streamed answer']);
        $viewport = self::viewport($demo);
        $ask = $demo->getByRole('button', ['name' => 'Ask a question']);

        // Each frame of the two answers: the end of the last message is never below the viewport. A new
        // observer runs after the observer of the controller and before the paint, so it reads what the
        // user sees. A timer after the frame can run after the next part of the answer, before its frame.
        $viewport->evaluate(<<<'JS'
            (el) => {
                window.below = 0
                const check = () => {
                    const last = [...el.querySelectorAll('[data-slot="message-scroller-item"]')].findLast((item) => item.offsetHeight > 0)
                    if (last) window.below = Math.max(window.below, last.getBoundingClientRect().bottom - el.getBoundingClientRect().bottom)
                }
                const frame = () => {
                    const observer = new ResizeObserver(() => {
                        check()
                        observer.disconnect()
                    })
                    observer.observe(el)
                    requestAnimationFrame(frame)
                }
                requestAnimationFrame(frame)
            }
            JS);

        foreach ([2, 4] as $count) {
            $ask->click();
            expect($demo->locator('[data-slot="message-scroller-item"]:not(:has([data-phem-stream]))'))->toHaveCount($count, ['timeout' => 15_000]);
        }

        self::assertTrue(self::atEnd($viewport));
        self::assertGreaterThan(100, $viewport->evaluate('(el) => el.scrollTop'));
        self::assertLessThan(2, $page->evaluate('window.below'));
    }

    public function testOlderMessagesDoNotMoveTheMessagesInView(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Older messages']);
        $viewport = self::viewport($demo);
        $first = $demo->getByText('Message 21', ['exact' => true]);
        $older = $demo->getByRole('button', ['name' => 'Load older messages']);

        foreach (['Message 11', 'Message 1'] as $text) {
            // The button is at the top of the viewport, and the older messages come between it and the
            // first message.
            $viewport->evaluate('(el) => { el.scrollTop = 0 }');
            $message = 'Message 11' === $text ? $first : $demo->getByText('Message 11', ['exact' => true]);
            $before = self::place($viewport, $message);
            $older->click();
            expect($demo->getByText($text, ['exact' => true]))->toHaveCount(1);
            $viewport->evaluate(self::STOPPED);

            self::assertEqualsWithDelta($before, self::place($viewport, $message), 1);
        }
    }

    public function testASavedConversationOpensAtItsLastQuestion(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Saved conversation']);

        self::assertEqualsWithDelta(64, self::place(self::viewport($demo), $demo->locator('[data-phem-message-scroller-anchor]')->last()), 1);
    }

    public function testALinkGoesToItsMessage(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Jump to a message']);
        $viewport = self::viewport($demo);

        $demo->getByRole('link', ['name' => 'Tuesday'])->click();

        expect($demo->getByRole('link', ['name' => 'Tuesday']))->toHaveAttribute('aria-current', 'true');
        self::assertEqualsWithDelta(0, self::place($viewport, $page->locator('#messages-tuesday')), 1);

        // The hash of the URL comes before the end of the conversation.
        $page->reload();
        $this->waitForControllers($page);
        self::assertEqualsWithDelta(0, self::place($viewport, $page->locator('#messages-tuesday')), 1);
    }

    public function testAPushFollowsTheEndOnly(): void
    {
        $room = 'scroller-'.bin2hex(random_bytes(4));
        $alice = $this->visit('/message-scroller/'.$room);
        self::assertResponseIsSuccessful();
        $bob = $this->visitInNewBrowser('/message-scroller/'.$room);
        $this->waitForStream($bob);
        $this->waitForControllers($bob);
        $messages = self::viewport($bob);
        self::assertTrue(self::atEnd($messages));

        // At the end, the new message comes in view.
        self::send($alice, 'One');
        expect($bob->locator('li')->last())->toHaveText('One');
        self::assertTrue(self::atEnd($messages));

        // Bob reads an old message: a push does not move it, also not a question.
        $messages->evaluate('(el) => { el.scrollTop = 90 }');
        expect($bob->locator('[data-slot="message-scroller-button"]'))->toHaveAttribute('data-visible', '');
        self::send($alice, 'Two?');
        expect($bob->locator('li')->last())->toHaveText('Two?');
        self::assertSame(90, $messages->evaluate('(el) => Math.round(el.scrollTop)'));

        // His own question goes to the top.
        self::send($bob, 'Three?');
        expect($bob->locator('li')->last())->toHaveText('Three?');
        self::assertEqualsWithDelta(64, self::place($messages, $bob->locator('li')->last()), 1);
    }

    public function testAGrowingMessageDoesNotHoldTheUserAtTheEnd(): void
    {
        $page = $this->visitComponent('message-scroller');
        $demo = $page->getByRole('region', ['name' => 'Demo']);
        $viewport = self::viewport($demo);
        $grow = '(el, height) => { el.querySelector("[data-slot=message-scroller-item]:last-child").style.paddingBottom = height + "px" }';

        $viewport->evaluate($grow, 200);
        $viewport->evaluate(self::STOPPED);
        self::assertTrue(self::atEnd($viewport));

        // A short move up is enough.
        $viewport->evaluate('(el) => { el.scrollTop -= 5 }');
        $viewport->evaluate(self::STOPPED);
        $top = $viewport->evaluate('(el) => el.scrollTop');
        $viewport->evaluate($grow, 400);
        $viewport->evaluate(self::STOPPED);
        self::assertSame($top, $viewport->evaluate('(el) => el.scrollTop'));

        // An image that loads above does not move the message in view.
        $last = $demo->locator('[data-slot="message-scroller-item"]')->last();
        $before = self::place($viewport, $last);
        $viewport->evaluate('(el) => { el.querySelector("[data-slot=message-scroller-item]").style.paddingBottom = "150px" }');
        $viewport->evaluate(self::STOPPED);
        self::assertEqualsWithDelta($before, self::place($viewport, $last), 1);
    }

    private static function viewport(LocatorInterface|PageInterface $scope): LocatorInterface
    {
        return $scope->locator('[data-slot="message-scroller-viewport"]');
    }

    private static function atEnd(LocatorInterface $viewport): bool
    {
        return $viewport->evaluate('(el) => el.scrollHeight > el.clientHeight && el.scrollHeight - el.clientHeight - el.scrollTop < 2');
    }

    private static function place(LocatorInterface $viewport, LocatorInterface $message): float
    {
        return (float) $message->boundingBox()['y'] - (float) $viewport->boundingBox()['y'];
    }

    private static function send(PageInterface $page, string $text): void
    {
        $page->getByLabel('Message', ['exact' => true])->fill($text);
        $page->getByRole('button', ['name' => 'Send'])->click();
        expect($page->locator('li')->last())->toHaveText($text);
    }
}
