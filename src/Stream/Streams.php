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

namespace Phem\Stream;

use Phem\Node;
use Phem\Rendering\FeedIdentity;
use Phem\Rendering\FeedItemToken;
use Phem\Rendering\Renderer;
use Phem\Routing\PageName;
use Phem\Toast;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Pushes Turbo Streams to the open pages with #[Broadcast], or with a component with
 * #[Broadcast], through the Mercure hub:
 * `$streams->toPage(GuestbookPage::class)->prepend('entries', <li>{{ entry.message }}</li>)`, or
 * a toast: `$streams->toPage(BoardPage::class)->toast->show('Ana moved PHEM-12')`.
 *
 * The markup is plain markup: an event handler or a `phem:bind` in it throws, so use refresh()
 * for interactive content. The same markup goes to all the viewers of the page: do not push data
 * for one user only.
 */
final class Streams implements ResetInterface
{
    /**
     * @var list<array{0: string, 1: TurboStream}> [topic, stream]
     */
    private array $queue = [];

    public function __construct(
        private readonly Renderer $renderer,
        private readonly StreamPublisher $publisher,
        private readonly Topics $topics = new Topics(),
        private readonly bool $private = false,
        private readonly BroadcastKeys $keys = new BroadcastKeys(),
        private readonly SenderToken $sender = new SenderToken(),
        private readonly ?FeedItemToken $feedTokens = null,
        private readonly FeedIdentity $feedIdentity = new FeedIdentity(),
        private readonly SenderRefreshes $refreshes = new SenderRefreshes(),
    ) {
    }

    /**
     * The streams to a page: to all its URLs, or with all its route values to one URL
     * (`toPage(OrderPage::class, ['order' => $order])`). An entity prop takes the entity, also a
     * Doctrine reference. A function page is its first-class callable.
     *
     * @param class-string|string|\Closure $page
     * @param array<string, mixed>         $values
     */
    public function toPage(string|\Closure $page, array $values = []): PageStreams
    {
        return new PageStreams($this, $this->topics->toPage(PageName::of($page), $values));
    }

    /**
     * The streams to a component with #[Broadcast]: to all the pages that render it. refresh()
     * with no target renders its instances again: all of them, or with the values of all its key
     * props only the instances with these values
     * (`toComponent(LikeButton::class, ['post' => $post])`).
     *
     * @param class-string|string|\Closure $component
     * @param array<string, mixed>         $key       the values of the key props
     */
    public function toComponent(string|\Closure $component, array $key = []): PageStreams
    {
        $name = ltrim(PageName::of($component), '\\');

        return new PageStreams($this, $this->topics->toComponent($name), [] !== $key ? $this->keys->ofInstance($name, $key) : $this->keys->ofComponent($name), $name);
    }

    /**
     * The streams to all the pages with #[Broadcast].
     */
    public function everywhere(): PageStreams
    {
        return new PageStreams($this, Topics::EVERYWHERE);
    }

    /**
     * Publishes the streams that wait, one update for each topic. The toasts go last, in their
     * own updates: a browser gets the refreshes of all the topics before a toast,
     * also the refreshes of an entity change after the handler, so the toast waits for them (see
     * PageToasts). Phem calls it at the end of a request, of a command, and of a message
     * of a Messenger worker: call it in another long process.
     */
    public function flush(): void
    {
        $updates = [];
        $toasts = [];
        $refreshes = [];
        foreach ($this->queue as [$topic, $stream]) {
            $html = $stream->toHtml();

            if (TurboStream::TOAST === $stream->action) {
                $toasts[$topic] = ($toasts[$topic] ?? '').$html;
                continue;
            }

            // The same refresh of a handler and of an entity change goes out once.
            if (TurboStream::REFRESH === $stream->action) {
                if (isset($refreshes[$topic][$html])) {
                    continue;
                }

                $refreshes[$topic][$html] = true;
            }

            $updates[$topic] = ($updates[$topic] ?? '').$html;
        }

        $this->queue = [];

        $groups = [];
        foreach (array_filter([$updates, $toasts]) as $group) {
            $groups[] = array_map(fn (string $topic, string $data): StreamUpdate => new StreamUpdate([$topic], $data, $this->private), array_keys($group), $group);
        }

        if ([] !== $groups) {
            $this->publisher->publish($groups);
        }
    }

    /**
     * A refresh and an item of a feed of an event request get the token of the event (see
     * SenderToken). The event renders the targets of its refreshes in its own page (see
     * SenderRefreshes).
     *
     * @internal see PageStreams and FeedPush
     */
    public function add(string $topic, TurboStream $stream): void
    {
        if (\in_array($stream->action, [TurboStream::REFRESH, TurboStream::FEED], true) && null !== $token = $this->sender->forRefresh()) {
            $stream = $stream->withSender($token);
            $this->refreshes->add($topic, $stream);
        }

        $this->queue[] = [$topic, $stream];
    }

    /**
     * A toast in the pages of the topic: in the pages with an element of `$targets` only, when it
     * is not null. A toast of an event request, with no `$toSender`, gets the token of the event:
     * the browser that sent the event does not show it (see SenderToken).
     *
     * @throws \InvalidArgumentException for a toast that JSON cannot encode (NAN, INF or text that
     *                                   is not UTF-8)
     *
     * @internal see PageToasts
     */
    public function toast(string $topic, ?string $targets, Toast $toast, bool $toSender): void
    {
        try {
            $detail = json_encode($toast->detail(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException(\sprintf('The toast cannot be JSON: %s.', $e->getMessage()), 0, $e);
        }

        $data = ['phem-toast' => $detail];
        $sender = $toSender ? null : $this->sender->forToast();

        $this->add($topic, new TurboStream(TurboStream::TOAST, $targets, many: null !== $targets, sender: $sender, data: $data));
    }

    /**
     * The key and the signed item of an item of a feed (see FeedPush): the token is valid only for
     * the instances with the broadcast key of the push.
     *
     * @internal see FeedPush
     *
     * @return array{0: string, 1: string}
     */
    public function feedItem(string $key, string $component, string $feed, object $item): array
    {
        $tokens = $this->feedTokens ?? throw new \LogicException('A push to a feed needs the phem.feed_item_token service.');
        [$class, $identifier] = $this->feedIdentity->of($feed, $item);

        return [$this->feedIdentity->key($feed, $item), $tokens->sign(FeedItemToken::pushScope($key), $component, $feed, $class, $identifier)];
    }

    /**
     * @param string|null $idScope the scope of the stable ids, or null for a random one (see Renderer::detached())
     *
     * @internal see PageStreams
     */
    public function render(Node $markup, ?string $idScope = null): string
    {
        return $this->renderer->detached($markup, $idScope);
    }

    /**
     * The place in the queue now: rollback() drops the streams after it.
     *
     * @internal see Phem\Handler\StreamsMiddleware
     */
    public function mark(): int
    {
        return \count($this->queue);
    }

    /**
     * @internal see Phem\Handler\StreamsMiddleware
     */
    public function rollback(int $mark): void
    {
        $this->queue = \array_slice($this->queue, 0, $mark);
    }

    public function reset(): void
    {
        $this->queue = [];
    }
}
