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

namespace Phem\Tests\Test;

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The #[Streamed] handlers of tests/Fixtures/app/src/Ui/Stream, with mount() and visit().
 */
final class StreamedHandlerTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see them).
    private const CHAT = 'App\Ui\Stream\Chat';
    private const SLOT_CHAT = 'App\Ui\Stream\SlotChat';
    private const FUNCTION_CHAT = 'App\Ui\Stream\FunctionChat';
    private const WRONG_CANCEL = 'App\Ui\Stream\WrongCancel';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testRendersTheTargetsAndTheStopButton(): void
    {
        $this->mount(self::CHAT)
            ->assertSelectorExists('p#answer[data-phem-stream$=".answer"]')
            ->assertSelectorExists('button#stop[data-phem-cancel][data-phem-loading][hidden]')
            ->assertSelectorNotExists('button#stop[data-phem-cancel=""]');
    }

    public function testRefusesPhemCancelOnAHandlerWithoutStreamed(): void
    {
        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('"phem:cancel" stops a #[Streamed] handler: add #[Streamed] to `save()`, or remove "phem:cancel".');

        $this->mount(self::WRONG_CANCEL);
    }

    public function testStreamsTheChunksBeforeTheMorph(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/stream')] as $tester) {
            $tester->click('#ask')
                ->assertStreamed('answer', 'Marie Curie was a physicist')
                ->assertStreamed('progress', '3 tokens')
                ->assertNotStreamed('log')
                // The morph renders the target again, and the state has the full answer.
                ->assertSelectorExists('#answer:empty')
                ->assertSelectorTextContains('#progress', '0 tokens')
                ->assertSelectorTextContains('li', 'Marie Curie was a physicist')
                ->assertAnnounced('The answer is ready');

            // The next action has its own chunks.
            $tester->click('#rows')->assertNotStreamed('answer');
        }
    }

    public function testStreamsMarkupWithItsComponents(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/stream')] as $tester) {
            $tester->click('#rows')->assertStreamed('log', 'SKU-1 importedSKU-2 imported');
        }
    }

    public function testAssertStreamedTellsWhatStreamed(): void
    {
        $tester = $this->mount(self::CHAT)->click('#ask');

        $this->assertFails(static fn () => $tester->assertStreamed('answer', 'Marie'), 'The last action did not stream "Marie" to "answer" (it streamed "Marie Curie was a physicist").');
        $this->assertFails(static fn () => $tester->assertStreamed('log', 'SKU-1'), 'The last action streamed nothing to "log".');
        $this->assertFails(static fn () => $tester->assertNotStreamed('answer'), 'The last action streamed to "answer".');
    }

    public function testFailsForAChunkWithNoTarget(): void
    {
        $this->assertFails(fn () => $this->mount(self::CHAT)->click('#nowhere'), 'A #[Streamed] handler sent a chunk to "missing", but its component has no `phem:stream="missing"` element.');
    }

    public function testAStreamWithoutStreamedThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Add #[Streamed] to');

        $this->mount(self::CHAT)->click('#plain');
    }

    public function testAClientErrorAfterAChunkHasItsStatus(): void
    {
        $this->visit('/stream')
            ->click('#deny')
            ->assertStatus(403)
            ->assertStreamed('answer', 'Marie')
            // No morph: the browser puts the old content back.
            ->assertSelectorExists('#answer:empty');
    }

    public function testAServerErrorAfterAChunkIsThrown(): void
    {
        $this->expectExceptionMessage('The model is down.');

        $this->visit('/stream')->click('#fail');
    }

    public function testARedirectAfterAChunk(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/stream')] as $tester) {
            $tester->click('#leave')
                ->assertStreamed('answer', 'Bye')
                ->assertRedirect('/about');
        }
    }

    public function testTheBrowserClosesTheStream(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/stream')] as $tester) {
            $tester->closeStreamAfter(1)
                ->click('#ask')
                // The append() of the first chunk throws StreamClosed: the handler stops there.
                ->assertStreamed('answer', 'Marie')
                ->assertNotStreamed('progress')
                ->assertSelectorNotExists('li');

            // Only the next event: this one streams to its end.
            $tester->click('#ask')->assertStreamed('answer', 'Marie Curie was a physicist');
        }
    }

    public function testAHandlerThatCatchesStreamClosedSendsNoAnswer(): void
    {
        foreach ([$this->mount(self::CHAT), $this->visit('/stream')] as $tester) {
            $tester->closeStreamAfter(2)
                ->click('#draft')
                ->assertStreamed('answer', 'One two')
                // The browser did not read the answer: it has the state before the event.
                ->assertSelectorTextContains('#stops', '0 stops')
                ->click('#rows')
                ->assertSelectorTextContains('#stops', '0 stops');
        }
    }

    public function testCloseStreamAfterNeedsAChunk(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->mount(self::CHAT)->closeStreamAfter(0);
    }

    /**
     * The targets are in the children (one and two components deep), a markup prop and an attribute
     * of other components, and in a template component.
     */
    public function testStreamsToTheMarkupThatAComponentGivesToOtherComponents(): void
    {
        foreach ([$this->mount(self::SLOT_CHAT), $this->visit('/slot-stream')] as $tester) {
            $tester->click('#ask');

            foreach (['answer', 'panel', 'attribute', 'title', 'line', 'dynamic'] as $target) {
                $tester
                    ->assertStreamed($target, 'The '.$target)
                    ->assertStreamed($target, 'The '.$target, in: '#'.$target)
                    ->assertSelectorExists('#'.$target.':empty');
            }

            $tester->assertNotStreamed('answer', in: '#note');
        }
    }

    public function testAComponentInTheChildrenKeepsItsOwnTarget(): void
    {
        foreach ([$this->mount(self::SLOT_CHAT), $this->visit('/slot-stream')] as $tester) {
            $tester->click('#write')
                ->assertStreamed('answer', 'A note', in: '#note')
                ->assertNotStreamed('answer', in: '#answer');
        }
    }

    public function testStreamsIntoTheMarkupOfAChunk(): void
    {
        foreach ([$this->mount(self::SLOT_CHAT), $this->visit('/slot-stream')] as $tester) {
            $tester->click('#nested')->assertStreamed('answer', 'Nested');
        }
    }

    public function testAFunctionComponentStreamsToTheChildrenOfAnotherComponent(): void
    {
        $this->mount(self::FUNCTION_CHAT)->click('#ask')->assertStreamed('answer', 'A function');
    }

    public function testAPageStreamsToItsOwnTarget(): void
    {
        $this->visit('/slot-stream')->click('#greet')->assertStreamed('greeting', 'Hello');
    }

    private function assertFails(\Closure $action, string $message): void
    {
        try {
            $action();
        } catch (AssertionFailedError $e) {
            self::assertStringContainsString($message, $e->getMessage());

            return;
        }

        self::fail(\sprintf('The action does not fail with "%s".', $message));
    }
}
