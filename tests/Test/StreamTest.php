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

use Phem\Attribute\Broadcast;
use Phem\Attribute\Component;
use Phem\DependencyInjection\TestPublisherPass;
use Phem\Event;
use Phem\Handler\BroadcastMiddleware;
use Phem\Handler\HandlerCall;
use Phem\Html;
use Phem\Rendering\Renderer;
use Phem\Stream\BroadcastKeys;
use Phem\Stream\MemoryPublisher;
use Phem\Stream\SenderToken;
use Phem\Stream\Streams;
use Phem\Stream\Topics;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\Guestbook;
use Phem\Tests\Fixtures\Replies;
use Phem\Tests\Fixtures\TestKernel;
use Phem\ToastType;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Error\RuntimeError;

/** The pushes of Phem\Stream\Streams to the pages with #[Broadcast] (tests/Fixtures/app/src/Ui/Push/GuestbookPage.phem). */
final class StreamTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAPageWithBroadcastConnectsToTheHubForItsTopics(): void
    {
        $page = $this->visit('/guestbook/lobby');

        $source = $page->document()->querySelector('[data-phem-stream-value]')?->getAttribute('data-phem-stream-value');
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        self::assertSame('/.well-known/mercure?match='.implode('&match=', array_map(rawurlencode(...), $topics->ofPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby']))), $source);
        // An HMAC of the names: no class name and no route value.
        self::assertStringNotContainsString('Guestbook', (string) $source);
        self::assertStringNotContainsString('lobby', (string) $source);
    }

    public function testAFunctionPageWithBroadcastGetsThePushes(): void
    {
        $other = $this->visit('/board/lobby')->assertSee('0 on the board');
        $this->visit('/guestbook/lobby')->click('#board');

        $other->receive()->assertSee('1 on the board');
    }

    public function testAComponentWithBroadcastGetsThePushesOnEachPageThatRendersIt(): void
    {
        $other = $this->visit('/inbox/lobby')->assertSee('0 in the inbox');
        $this->visit('/guestbook/lobby')->click('#inbox');

        $other->receive()->assertSee('1 in the inbox');
    }

    public function testAPageConnectsForItsComponentsWithBroadcast(): void
    {
        $page = $this->visit('/inbox/lobby');

        $source = $page->document()->querySelector('[data-phem-stream-value]')?->getAttribute('data-phem-stream-value');
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        // Only the topic of the component: the page has no #[Broadcast].
        self::assertSame('/.well-known/mercure?match='.rawurlencode($topics->toComponent('App\Ui\Push\GuestbookInbox')), $source);
    }

    public function testAnEventKeepsTheComponentsWithBroadcast(): void
    {
        $other = $this->visit('/inbox/lobby')->click('#open')->assertSee('0 in the inbox, open');
        $this->visit('/guestbook/lobby')->click('#inbox');

        $other->receive()->assertSee('1 in the inbox, open');
    }

    public function testAPageWithNoBroadcastDoesNotConnect(): void
    {
        $this->visit('/notify')->assertSelectorNotExists('[data-phem-stream-value]');
    }

    public function testAPushAddsTheMarkupAndRefreshesAComponentInTheOtherTabs(): void
    {
        $other = $this->visit('/guestbook/lobby')
            ->click('#toggle')
            ->assertSee('0 entries, open');

        // The user who signs gets the push too: the handler changes only the form.
        $this->visit('/guestbook/lobby')
            ->fill('input[name=text]', 'Hello')
            ->click('#sign')
            ->assertDontSee('Hello')
            ->receive()
            ->assertSee('Hello');

        // The prepend adds the entry, and the refresh renders the stats again, with their state.
        $other->assertDontSee('Hello')
            ->receive()
            ->assertSelectorTextContains('#entry-1', 'Hello')
            ->assertSee('1 entries, open')
            // The next event keeps the new data and the state.
            ->click('#toggle')
            ->assertSee('1 entries')
            ->assertDontSee('open');
    }

    public function testTheNextEventRendersTheComponentThatAPushChanged(): void
    {
        $other = $this->visit('/guestbook/lobby');
        $this->visit('/guestbook/lobby')->click('#note');
        $other->receive()->assertSee('A note');

        // The list is stale: the next event renders it again, with the entries of the server.
        $other->click('#toggle')
            ->assertDontSee('A note')
            ->assertSee('0 entries, open');
    }

    public function testAPushThatRemovesTheElementOfAComponentMakesItsParentStale(): void
    {
        $signer = $this->visit('/guestbook/lobby');
        $signer->fill('input[name=text]', 'Hi')->click('#sign');
        $other = $this->visit('/guestbook/lobby')->assertSelectorCount(1, '#entries [data-phem-c]');
        $signer->click('#forget');

        // The push removes the <li> of the entry, which has the fiber id of the entry: the list
        // is stale, and it renders again with the next event.
        $other->receive()
            ->assertDontSee('Hi')
            ->assertSelectorCount(0, '#entries [data-phem-c]')
            ->click('#toggle')
            ->assertSelectorCount(0, '#entries [data-phem-c]')
            ->assertSee('0 entries');
    }

    public function testAStaleRootKeepsTheStateOfItsComponents(): void
    {
        $other = $this->visit('/guestbook/lobby');
        $this->visit('/guestbook/lobby')->click('#welcome');
        $other->receive()->assertSee('Welcome back');

        // The event renders the <Root> again (stale), with its components and their state.
        $other->click('#toggle')
            ->assertSee('0 entries, open')
            ->assertSee('Welcome')
            ->assertDontSee('Welcome back')
            ->click('#toggle')
            ->assertSee('0 entries')
            ->assertDontSee('open');
    }

    public function testThePushOfTheUserWhoMadeTheChangeDoesNotShowTheItemTwoTimes(): void
    {
        $page = $this->visit('/guestbook/lobby')
            ->fill('input[name=text]', 'Once')
            ->click('#sign')
            ->receive();

        $page->assertSelectorCount(1, '#entry-1');
    }

    public function testAPushToOneUrlDoesNotGoToTheOtherUrlsOfThePage(): void
    {
        $other = $this->visit('/guestbook/kitchen');
        $this->visit('/guestbook/lobby')->fill('input[name=text]', 'Lobby only')->click('#sign');

        $other->receive()->assertDontSee('Lobby only')->assertSee('0 entries');
    }

    public function testTheStreamsOfAHandlerThatThrowsAreDropped(): void
    {
        $page = $this->visit('/guestbook/lobby');

        try {
            $page->click('#fail');
            self::fail('The handler did not throw.');
        } catch (\RuntimeException $e) {
            self::assertSame('The handler failed.', $e->getMessage());
        }

        $publisher = static::getContainer()->get(TestPublisherPass::ID);
        \assert($publisher instanceof MemoryPublisher);
        self::assertSame([], $publisher->updates());
    }

    public function testPushedMarkupCannotHaveAHandler(): void
    {
        // Twig gives the line of the markup in the .phem file.
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('A pushed stream is plain markup, but it has an event handler');

        $this->visit('/guestbook/lobby')->click('#interactive');
    }

    public function testPushedMarkupCannotHaveTheHandlersOfMarkupThatRenderedInThePage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A pushed stream is plain markup, but it has a component or a handler of this page');

        $renderer = static::getContainer()->get('phem.renderer');
        \assert($renderer instanceof Renderer);
        $renderer->detached(new Html('<button data-phem-on-click="phem0123456789ab.f1">Save</button>'));
    }

    public function testAPushInARenderDoesNotChangeTheRenderPass(): void
    {
        $renderer = static::getContainer()->get('phem.renderer');
        \assert($renderer instanceof Renderer);
        $pass = $renderer->pass();

        self::assertSame('<b>Hi</b>', $renderer->detached(new Html('<b>Hi</b>')));
        self::assertSame($pass, $renderer->pass());
    }

    public function testAPageWithNoBroadcastGetsNoStreams(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The streams go to the pages with #[Broadcast], but "App\Ui\Notify\NotifyPage" has no #[Phem\Attribute\Broadcast] attribute.');

        $this->visit('/guestbook/lobby')->click('#elsewhere');
    }

    public function testTheUpdatesArePublicWithNoSubscriberKey(): void
    {
        $this->visit('/guestbook/lobby')->fill('input[name=text]', 'Hi')->click('#sign');

        $publisher = static::getContainer()->get(TestPublisherPass::ID);
        \assert($publisher instanceof MemoryPublisher);
        [$update] = $publisher->updates();
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        self::assertSame([$topics->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby'])], $update['topics']);
        self::assertFalse($update['private']);
        // The refresh of an event has its token (see SenderToken).
        self::assertMatchesRegularExpression('#^<turbo-stream action="prepend" target="entries"><template><li id="entry-1">Hi</li></template></turbo-stream><turbo-stream action="phem-refresh" target="stats" data-phem-sender="[0-9a-f]{24}"></turbo-stream>$#', $update['data']);
    }

    public function testAComponentWithBroadcastHasItsKeysInItsElement(): void
    {
        $page = $this->visit('/likes');
        $keys = static::getContainer()->get('phem.broadcast_keys');
        \assert($keys instanceof BroadcastKeys);

        $component = $page->document()->getElementById('likes-lobby')?->closest('[data-phem-c]');
        $all = $keys->ofComponent('App\Ui\Push\GuestbookLikes');

        self::assertSame($all.' '.$keys->ofInstance('App\Ui\Push\GuestbookLikes', ['room' => 'lobby']), $component?->getAttribute(BroadcastKeys::ATTRIBUTE));
        // An HMAC of the names: no class name and no value.
        self::assertStringNotContainsString('lobby', $all);
    }

    public function testAHandlerWithBroadcastRefreshesTheInstancesOfItsKeyInTheOtherTabs(): void
    {
        // The handler with no #[Broadcast] sends no update.
        $other = $this->visit('/likes')->click('#open-hall')->assertSee('0 likes in hall, open');
        $this->visit('/likes')->click('#like-lobby')->assertSee('1 likes in lobby');

        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);
        $keys = static::getContainer()->get('phem.broadcast_keys');
        \assert($keys instanceof BroadcastKeys);
        [$update] = $this->updates();

        self::assertSame([$topics->toComponent('App\Ui\Push\GuestbookLikes')], $update['topics']);
        self::assertMatchesRegularExpression('#^<turbo-stream action="phem-refresh" targets="\[data-phem-broadcast~=&quot;'.preg_quote($keys->ofInstance('App\Ui\Push\GuestbookLikes', ['room' => 'lobby']), '#').'&quot;\]" data-phem-sender="[0-9a-f]{24}"></turbo-stream>$#', $update['data']);

        // Only the instance of the lobby renders again: the other keeps its state.
        $other->assertSee('0 likes in lobby')
            ->receive()
            ->assertSee('1 likes in lobby')
            ->assertSee('0 likes in hall, open');
    }

    public function testAClosureWithBroadcastRefreshesTheComponent(): void
    {
        $other = $this->visit('/likes');
        $this->visit('/likes')->click('#cheer-lobby')->assertSee('1 likes in lobby');

        $other->receive()->assertSee('1 likes in lobby');
    }

    public function testAClosureWithBroadcastNeedsAComponentThatBroadcasts(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has #[Broadcast], but the component does not broadcast');

        $component = new class {
            public function handler(): \Closure
            {
                return #[Broadcast] fn () => null;
            }
        };

        $this->broadcastMiddleware()->handle(new HandlerCall($component->handler(), new Event('click'), Replies::make()), static fn (): mixed => null);
    }

    public function testAHandlerWithNoBroadcastDoesNotRefreshWhenOtherHandlersHaveIt(): void
    {
        $this->visit('/likes')->click('#open-lobby')->assertSee('0 likes in lobby, open');

        self::assertSame([], $this->updates());
    }

    public function testEachHandlerRefreshesTheComponentWhenNoHandlerHasBroadcast(): void
    {
        $other = $this->visit('/inbox/lobby');
        $this->visit('/inbox/lobby')->click('#open');

        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);
        $keys = static::getContainer()->get('phem.broadcast_keys');
        \assert($keys instanceof BroadcastKeys);
        [$update] = $this->updates();

        self::assertSame([$topics->toComponent('App\Ui\Push\GuestbookInbox')], $update['topics']);
        self::assertStringContainsString('targets="[data-phem-broadcast~=&quot;'.$keys->ofComponent('App\Ui\Push\GuestbookInbox').'&quot;]"', $update['data']);

        // The other tab renders it again, with its own state.
        $other->receive()->assertSee('0 in the inbox')->assertDontSee('open');
    }

    public function testTheTabThatSentTheEventSkipsTheComponentOfTheHandler(): void
    {
        $page = $this->visit('/likes')->click('#like-lobby')->assertSee('1 likes in lobby');
        [$update] = $this->updates();

        self::assertMatchesRegularExpression('/data-phem-sender="[0-9a-f]{24}"/', $update['data']);

        // The tab that sent the event does not render the component again: it does not see a
        // change after the event. Another tab does.
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Like');

        $page->receive()->assertSee('1 likes in lobby');
    }

    public function testAPushedToastShowsInTheOtherBrowsersButNotInTheBrowserOfTheEvent(): void
    {
        $other = $this->visit('/guestbook/lobby');

        // The browser of the event shows its reply, and not the toast of its push.
        $this->visit('/guestbook/lobby')
            ->click('#wave')
            ->assertToast('You waved')
            ->receive()
            ->assertNotDispatched('toast');

        $other->receive()
            ->assertToast('Someone waved', ToastType::Info, 'Guestbook')
            ->assertDispatched('toast', ['message' => 'Someone waved', 'type' => 'info', 'title' => 'Guestbook', 'anchor' => 'stats']);
    }

    public function testAPushedToastWithToSenderShowsInTheBrowserOfTheEventToo(): void
    {
        $other = $this->visit('/guestbook/lobby');

        $this->visit('/guestbook/lobby')
            ->click('#shout')
            ->assertNotDispatched('toast')
            ->receive()
            ->assertToast('Listen, everyone', ToastType::Warning);

        $other->receive()->assertToast('Listen, everyone', ToastType::Warning);
    }

    public function testAPushedToastGoesOnlyToTheUrlOfThePush(): void
    {
        $other = $this->visit('/guestbook/kitchen');
        $this->visit('/guestbook/lobby')->click('#wave');

        $other->receive()->assertNotDispatched('toast');
    }

    public function testAToastOfAnotherProcessHasNoSender(): void
    {
        $page = $this->visit('/guestbook/lobby');
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $streams->toPage('App\Ui\Push\GuestbookPage')->toast->warning('Back in 5 minutes', 0, data: ['until' => '12:05']);
        $streams->flush();

        [$update] = $this->updates();
        self::assertSame('<turbo-stream action="phem-toast" data-phem-toast="{&quot;message&quot;:&quot;Back in 5 minutes&quot;,&quot;type&quot;:&quot;warning&quot;,&quot;duration&quot;:0,&quot;data&quot;:{&quot;until&quot;:&quot;12:05&quot;}}"></turbo-stream>', $update['data']);

        $page->receive()->assertDispatched('toast', ['message' => 'Back in 5 minutes', 'type' => 'warning', 'duration' => 0, 'data' => ['until' => '12:05']]);
    }

    public function testAToastOfAComponentShowsOnlyInThePagesWithAnInstanceOfItsKey(): void
    {
        $page = $this->visit('/likes');
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $streams->toComponent('App\Ui\Push\GuestbookLikes', ['room' => 'attic'])->toast->show('A like in the attic');
        $streams->flush();
        $page->receive()->assertNotDispatched('toast');

        $streams->toComponent('App\Ui\Push\GuestbookLikes', ['room' => 'hall'])->toast->show('A like in the hall');
        $streams->toComponent('App\Ui\Push\GuestbookLikes')->toast->show('A like somewhere');
        $streams->flush();
        $page->receive()->assertToast('A like in the hall')->assertToast('A like somewhere');
    }

    public function testAPushedToastOfAComponentHasTheKeyOfItsStreams(): void
    {
        $page = $this->visit('/likes');
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        // Two streams at the same time: each toast takes the key of its own streams.
        $hall = $streams->toComponent('App\Ui\Push\GuestbookLikes', ['room' => 'hall']);
        $attic = $streams->toComponent('App\Ui\Push\GuestbookLikes', ['room' => 'attic']);

        $attic->toast->success('A like in the attic');
        $streams->flush();
        $page->receive()->assertNotDispatched('toast');

        $hall->toast->success('A like in the hall');
        $streams->flush();
        $page->receive()->assertToast('A like in the hall', ToastType::Success);
    }

    public function testThePageThatAHandlerRedirectsFromDoesNotShowItsPushedToast(): void
    {
        $other = $this->visit('/guestbook/lobby');
        $page = $this->visit('/guestbook/lobby')->click('#leave')->assertRedirect('/guestbook/kitchen');

        [$update] = $this->updates();
        self::assertMatchesRegularExpression('/data-phem-sender="[0-9a-f]{24}"/', $update['data']);

        $page->receive()->assertNotDispatched('toast');
        $other->receive()->assertToast('Someone left');
    }

    public function testTheToastsGoOutAfterTheOtherUpdatesOfTheRequest(): void
    {
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        // The toast to all the URLs comes first, and the refresh of one URL (as an entity change
        // at the commit) after it.
        $streams->toPage('App\Ui\Push\GuestbookPage')->toast->show('Someone signed');
        $streams->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby'])->refresh('stats')->toast->show('In the lobby');
        $streams->flush();

        $updates = $this->updates();
        self::assertSame([$topics->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby'])], $updates[0]['topics']);
        self::assertSame('<turbo-stream action="phem-refresh" target="stats"></turbo-stream>', $updates[0]['data']);
        self::assertSame([$topics->toPage('App\Ui\Push\GuestbookPage')], $updates[1]['topics']);
        self::assertStringContainsString('Someone signed', $updates[1]['data']);
        self::assertSame([$topics->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby'])], $updates[2]['topics']);
        self::assertStringContainsString('In the lobby', $updates[2]['data']);
        self::assertCount(3, $updates);
    }

    public function testEachTypeOfAPushedToastHasAMethodAndTheChainGoesOn(): void
    {
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        $page = $streams->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby']);
        self::assertSame($page, $page->toast->info('a'));

        $page->toast->success('b')->toast->warning('c')->toast->error('d', title: 'Guestbook', toSender: true)->refresh('stats');
        $streams->flush();

        // The refresh goes out first, and the toasts of the topic after it, in one update.
        $updates = $this->updates();
        $lobby = [$topics->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby'])];
        self::assertCount(2, $updates);
        self::assertSame($lobby, $updates[0]['topics']);
        self::assertSame('<turbo-stream action="phem-refresh" target="stats"></turbo-stream>', $updates[0]['data']);
        self::assertSame($lobby, $updates[1]['topics']);

        preg_match_all('/data-phem-toast="([^"]*)"/', $updates[1]['data'], $matches);
        $toasts = array_map(static fn (string $detail): array => json_decode(html_entity_decode($detail), true, flags: \JSON_THROW_ON_ERROR), $matches[1]);
        self::assertSame([
            ['message' => 'a', 'type' => 'info'],
            ['message' => 'b', 'type' => 'success'],
            ['message' => 'c', 'type' => 'warning'],
            ['message' => 'd', 'type' => 'error', 'title' => 'Guestbook'],
        ], $toasts);
    }

    /**
     * @param 'info'|'success'|'warning'|'error' $method
     */
    #[DataProvider('provideToastTypes')]
    public function testEachTypeMethodOfAPushedToastGivesAllTheOptionsToShow(string $method, ToastType $type): void
    {
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $sender = static::getContainer()->get('phem.sender_token');
        \assert($sender instanceof SenderToken);

        // In an event: a toast with no `$toSender` gets the token of the event.
        $sender->startEvent();
        $page = $streams->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby']);
        $page->toast->{$method}('Moved', 4000, 'Board', 'move-7', 'Undo', ['card' => 7], 'card-7', 'board');
        $page->toast->{$method}('Moved', toSender: true);
        $streams->flush();
        $sender->endEvent();

        $updates = $this->updates();
        self::assertCount(1, $updates);
        preg_match_all('/<turbo-stream ([^>]*)>/', $updates[0]['data'], $matches);
        self::assertCount(2, $matches[1]);
        self::assertStringContainsString('data-phem-sender="'.$sender->issued().'"', $matches[1][0]);
        self::assertStringNotContainsString('data-phem-sender', $matches[1][1]);

        preg_match_all('/data-phem-toast="([^"]*)"/', $updates[0]['data'], $matches);
        $toasts = array_map(static fn (string $detail): array => json_decode(html_entity_decode($detail), true, flags: \JSON_THROW_ON_ERROR), $matches[1]);
        self::assertSame([
            ['message' => 'Moved', 'type' => $type->value, 'duration' => 4000, 'title' => 'Board', 'id' => 'move-7', 'action' => 'Undo', 'anchor' => 'card-7', 'viewport' => 'board', 'data' => ['card' => 7]],
            ['message' => 'Moved', 'type' => $type->value],
        ], $toasts);
    }

    /**
     * @return iterable<string, array{string, ToastType}>
     */
    public static function provideToastTypes(): iterable
    {
        yield 'info' => ['info', ToastType::Info];
        yield 'success' => ['success', ToastType::Success];
        yield 'warning' => ['warning', ToastType::Warning];
        yield 'error' => ['error', ToastType::Error];
    }

    public function testTheStreamsOfAPageKeepNoReferenceToTheirToasts(): void
    {
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        // A loose comparison throws on a reference cycle ("Nesting level too deep").
        $page = $streams->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby']);
        self::assertTrue($page == $streams->toPage('App\Ui\Push\GuestbookPage', ['room' => 'lobby']));
        self::assertSame($page, $page->toast->show('a'));
    }

    public function testAPushedToastThatJsonCannotEncodeIsAnInvalidArgument(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The toast cannot be JSON: Inf and NaN cannot be JSON encoded.');

        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toPage('App\Ui\Push\GuestbookPage')->toast->show('Done', data: ['ratio' => \NAN]);
    }

    public function testAPushedToastHasAMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The message of a toast cannot be empty.');

        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toPage('App\Ui\Push\GuestbookPage')->toast->show(' ');
    }

    public function testAnotherActionKeepsAnEmptyTarget(): void
    {
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toPage('App\Ui\Push\GuestbookPage')->remove('');
        $streams->flush();
        [$update] = $this->updates();

        // Turbo finds no element, as before: only a refresh with no target is the page.
        self::assertSame('<turbo-stream action="remove" target=""></turbo-stream>', $update['data']);
    }

    public function testARefreshHasNoEmptyTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The target of a refresh is the id of an element');

        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toPage('App\Ui\Push\GuestbookPage')->refresh('');
    }

    public function testTheStreamsRefreshTheInstancesOfAKey(): void
    {
        $other = $this->visit('/likes')->click('#open-lobby')->click('#open-hall');
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $guestbook->add('lobby', 'Like');
        $guestbook->add('hall', 'Like');
        $streams->toComponent('App\Ui\Push\GuestbookLikes', ['room' => 'hall'])->refresh();
        $streams->flush();

        $other->receive()
            ->assertSee('0 likes in lobby, open')
            ->assertSee('1 likes in hall, open');
    }

    public function testTheStreamsRefreshAllTheInstancesOfAComponent(): void
    {
        $other = $this->visit('/likes');
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $guestbook->add('lobby', 'Like');
        $guestbook->add('hall', 'Like');
        $streams->toComponent('App\Ui\Push\GuestbookLikes')->refresh();
        $streams->flush();

        $other->receive()
            ->assertSee('1 likes in lobby')
            ->assertSee('1 likes in hall');
    }

    public function testARefreshOfAPageThatIsNotFoundAnyMoreLoadsThePageAgain(): void
    {
        $page = $this->visit('/rooms/lobby')->assertSee('Room lobby');
        $other = $this->visit('/rooms/lobby');

        $this->closeRoom('lobby');

        // A refresh has no handler: the browser loads the page again, and shows the 404 page.
        $page->receive()->assertReload();

        // A handler of the page shows the error, as for any failed event.
        $other->click('#save')->assertStatus(404);
    }

    public function testAKeyThatMountSetsSendsTheRefreshOnlyToItsInstances(): void
    {
        $lobby = $this->visit('/mine?room=lobby')->assertSee('0 in my room');
        $hall = $this->visit('/mine?room=hall')->assertSee('0 in my room');
        $keys = static::getContainer()->get('phem.broadcast_keys');
        \assert($keys instanceof BroadcastKeys);

        // The element of each instance has the key of its room.
        $hallKey = $keys->ofInstance('App\Ui\Push\GuestbookMine', ['room' => 'hall']);
        self::assertStringContainsString($hallKey, $hall->html());
        self::assertStringNotContainsString($hallKey, $lobby->html());

        $guestbook = static::getContainer()->get(Guestbook::class);
        $streams = static::getContainer()->get('phem.streams');
        \assert($guestbook instanceof Guestbook && $streams instanceof Streams);
        $guestbook->add('hall', 'Hi');
        $guestbook->add('lobby', 'Hi');
        $streams->toComponent('App\Ui\Push\GuestbookMine', ['room' => 'hall'])->refresh();
        $streams->flush();

        $hall->receive()->assertSee('1 in my room');
        $lobby->receive()->assertSee('0 in my room');
    }

    public function testTheTabThatSentTheEventSkipsTheRefreshOfAServiceForWhatTheEventRendered(): void
    {
        $other = $this->visit('/rooms/lobby')->assertSee('0 entries');
        $page = $this->visit('/rooms/lobby')->click('#post')->assertSee('1 entries');

        // A change after the event, with no push: only a refresh shows it.
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Later');

        // The handler rendered the page: its tab does not refresh it. The other tab does.
        $page->receive()->assertSee('1 entries');
        $other->receive()->assertSee('2 entries');
    }

    public function testTheEventRendersTheComponentThatItRefreshesWithTheComponentsThatItKeeps(): void
    {
        $other = $this->visit('/like-shelves');
        $page = $this->visit('/like-shelves')->click('#shelf-like-lobby')->assertSelectorTextContains('#shelf-lobby', '1 likes');

        // A change after the event, with no push: only a refresh shows it.
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Later');

        // The event rendered the shelf with its count, as the refresh would: its tab does not
        // refresh it. The other tab does, and keeps its own state.
        $page->receive()->assertSelectorTextContains('#shelf-count-lobby', '0 entries');
        $other->receive()
            ->assertSelectorTextContains('#shelf-count-lobby', '1 entries')
            ->assertSelectorTextContains('#shelf-lobby', '0 likes');
    }

    public function testTheEventRendersThePageThatItRefreshesWithTheComponentsThatItKeeps(): void
    {
        $other = $this->visit('/shelf-rooms/lobby');
        $page = $this->visit('/shelf-rooms/lobby')->click('#shelf-post')->assertSee('1 posts');

        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Later');

        $page->receive()->assertSee('0 entries');
        $other->receive()->assertSee('1 entries');
    }

    public function testTheEventRendersThePageOfARefreshOfAllThePages(): void
    {
        $page = $this->visit('/shelf-rooms/lobby')->click('#shelf-post-everywhere')->assertSee('1 posts');

        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Later');

        $page->receive()->assertSee('0 entries');
    }

    public function testTheTabThatSentTheEventRefreshesAComponentThatTheEventDidNotRender(): void
    {
        $page = $this->visit('/like-shelves')->click('#shelf-nudge-lobby');

        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $guestbook->add('lobby', 'Later');
        $guestbook->add('hall', 'Later');

        // The event rendered the shelf of the lobby (its handler refreshes it too), not the shelf
        // of the hall: its tab refreshes the hall only.
        $page->receive()
            ->assertSelectorTextContains('#shelf-count-lobby', '0 entries')
            ->assertSelectorTextContains('#shelf-count-hall', '1 entries');
    }

    public function testTheTabThatSentTheEventRefreshesWhatTheEventDidNotRender(): void
    {
        // The form signs: the stats are another component, which the event did not render.
        $page = $this->visit('/guestbook/lobby')->fill('input[name=text]', 'Hi')->click('#sign')->assertSee('0 entries');

        $page->receive()->assertSee('1 entries');
    }

    public function testAHandlerOfAComponentWithHandlersFalseDoesNotRefreshTheOtherTabs(): void
    {
        $this->visit('/bags')->click('#add-lobby')->assertSee('1 in the bag of lobby');

        self::assertSame([], $this->updates());
    }

    public function testAComponentWithHandlersFalseGetsTheStreamsOfItsKey(): void
    {
        $page = $this->visit('/bags');
        $topics = static::getContainer()->get('phem.topics');
        \assert($topics instanceof Topics);

        // The page connects to the hub for the topic of the component.
        $source = $page->document()->querySelector('[data-phem-stream-value]')?->getAttribute('data-phem-stream-value');
        self::assertSame('/.well-known/mercure?match='.rawurlencode($topics->toComponent('App\Ui\Push\GuestbookBag')), $source);

        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $guestbook->add('lobby', 'Item');
        $guestbook->add('hall', 'Item');
        $streams->toComponent('App\Ui\Push\GuestbookBag', ['room' => 'hall'])->refresh();
        $streams->flush();

        $page->receive()
            ->assertSee('0 in the bag of lobby')
            ->assertSee('1 in the bag of hall');
    }

    public function testAClosureWithBroadcastNeedsAComponentWhoseHandlersRefreshIt(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has #[Broadcast], but the class has #[Broadcast(handlers: false)], so no handler refreshes it.');

        $component = new #[Component(), Broadcast(handlers: false)] class {
            public function handler(): \Closure
            {
                return #[Broadcast] fn () => null;
            }
        };

        $this->broadcastMiddleware()->handle(new HandlerCall($component->handler(), new Event('click'), Replies::make()), static fn (): mixed => null);
    }

    public function testAClosureCannotHaveHandlersFalse(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has #[Broadcast(handlers: false)]: only a class component can have the "handlers" argument.');

        $component = new #[Broadcast] class {
            public function handler(): \Closure
            {
                return #[Broadcast(handlers: false)] fn () => null;
            }
        };

        $this->broadcastMiddleware()->handle(new HandlerCall($component->handler(), new Event('click'), Replies::make()), static fn (): mixed => null);
    }

    public function testTheStreamsOfAComponentRefreshItsReplacement(): void
    {
        // src/Ui/Common/Tally.phem replaces the Tally of acme/ui, with no #[Broadcast] of its own.
        $other = $this->visit('/replaced/tally')
            ->assertSelectorTextContains('#tally-lobby', '0 in lobby')
            ->assertSelectorTextContains('#tally-hall', '0 in hall');
        $guestbook = static::getContainer()->get(Guestbook::class);
        \assert($guestbook instanceof Guestbook);
        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);

        $guestbook->add('lobby', 'Like');
        $guestbook->add('hall', 'Like');
        $streams->toComponent('Acme\Ui\Tally', ['room' => 'hall'])->refresh();
        $streams->flush();

        $other->receive()
            ->assertSelectorTextContains('#tally-lobby', '0 in lobby')
            ->assertSelectorTextContains('#tally-hall', '1 in hall');
    }

    public function testTheKeyOfARefreshHasTheKeyPropsOfTheComponent(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The key of the component "App\Ui\Push\GuestbookLikes" has no prop "id": give the values of its key props ("room").');

        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toComponent('App\Ui\Push\GuestbookLikes', ['id' => 1]);
    }

    public function testAComponentWithNoKeyGetsNoValuesOfAKey(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The component "App\Ui\Push\GuestbookInbox" has no #[BroadcastKey]: give no values');

        $streams = static::getContainer()->get('phem.streams');
        \assert($streams instanceof Streams);
        $streams->toComponent('App\Ui\Push\GuestbookInbox', ['room' => 'lobby']);
    }

    public function testAHandlerWithBroadcastIsAHandlerOfAComponent(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('::like()" has #[Broadcast], but "class@anonymous');

        $component = new class {
            #[Broadcast]
            public function like(): void
            {
            }
        };

        $this->broadcastMiddleware()->handle(new HandlerCall($component->like(...), new Event('click'), Replies::make()), static fn (): mixed => null);
    }

    public function testReceiveNeedsAPageWithBroadcast(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('The page has no #[Broadcast]: it gets no pushes.');

        $this->visit('/notify')->receive();
    }

    /** @return list<array{topics: list<string>, data: string, private: bool}> */
    private function updates(): array
    {
        $publisher = static::getContainer()->get(TestPublisherPass::ID);
        \assert($publisher instanceof MemoryPublisher);

        return $publisher->updates();
    }

    /** Closes a room of the guestbook, and pushes a refresh to its pages (as a listener of the app). */
    private function closeRoom(string $room): void
    {
        $guestbook = static::getContainer()->get(Guestbook::class);
        $streams = static::getContainer()->get('phem.streams');
        \assert($guestbook instanceof Guestbook && $streams instanceof Streams);

        $guestbook->close($room);
        $streams->toPage('App\Ui\Push\RoomPage', ['room' => $room])->refresh();
        $streams->flush();
    }

    private function broadcastMiddleware(): BroadcastMiddleware
    {
        $middleware = static::getContainer()->get('phem.handler_middleware.broadcast');
        \assert($middleware instanceof BroadcastMiddleware);

        return $middleware;
    }
}
