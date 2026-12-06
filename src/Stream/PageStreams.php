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
use Phem\Toast;
use Phem\ToastType;

/**
 * The streams to one topic (see Streams::toPage() and Streams::toComponent()). Each method takes
 * the id of the target element in the page, and returns the same object for the next stream.
 * refresh() can also take no target: the component of Streams::toComponent(), or the page.
 * toast() takes no target: it shows in the `phem-toast` element of the page.
 */
final class PageStreams
{
    /**
     * @param string|null $key       the key of the instances of Streams::toComponent() (see BroadcastKeys)
     * @param string|null $component the component of Streams::toComponent()
     *
     * @internal use Streams::toPage(), Streams::toComponent() or Streams::everywhere()
     */
    public function __construct(
        private readonly Streams $streams,
        public readonly string $topic,
        public readonly ?string $key = null,
        public readonly ?string $component = null,
    ) {
    }

    /**
     * The changes of a feed of the component of Streams::toComponent() (see Phem\Feed): each
     * browser renders the new items itself, with its own access rules, and their handlers work.
     *
     * @throws \LogicException when the streams are not for a component
     */
    public function feed(string $name): FeedPush
    {
        if (null === $this->component || null === $this->key) {
            throw new \LogicException(\sprintf('A push to the feed "%s" goes to the instances of a component: use Streams::toComponent(), not toPage() or everywhere().', $name));
        }

        return new FeedPush($this->streams, $this->topic, $this->key, $this->component, $name);
    }

    /**
     * Adds the markup at the end of the target.
     */
    public function append(string $target, Node $markup): self
    {
        return $this->add('append', $target, $markup);
    }

    /**
     * Adds the markup at the start of the target.
     */
    public function prepend(string $target, Node $markup): self
    {
        return $this->add('prepend', $target, $markup);
    }

    /**
     * Adds the markup before the target.
     */
    public function before(string $target, Node $markup): self
    {
        return $this->add('before', $target, $markup);
    }

    /**
     * Adds the markup after the target.
     */
    public function after(string $target, Node $markup): self
    {
        return $this->add('after', $target, $markup);
    }

    /**
     * Replaces the target with the markup. With `$morph` (the default), the browser morphs the
     * target, so the focus, a field that the user changes, and the client attributes stay.
     */
    public function replace(string $target, Node $markup, bool $morph = true): self
    {
        return $this->add('replace', $target, $markup, $morph);
    }

    /**
     * Replaces the content of the target with the markup, with a morph by default (see replace()).
     */
    public function update(string $target, Node $markup, bool $morph = true): self
    {
        return $this->add('update', $target, $markup, $morph);
    }

    /**
     * Removes the target.
     */
    public function remove(string $target): self
    {
        $this->streams->add($this->topic, new TurboStream('remove', $target));

        return $this;
    }

    /**
     * Renders the component around the target again in each browser, with a normal event: its own
     * state and its access rules. As after Reply::refresh(), a component with no #[State] reads
     * its data again in mount(), and a #[State] keeps the value of the browser.
     *
     * With no target, it renders again the instances of the component of Streams::toComponent()
     * (all of them, or the instances of its key), or the content of the page.
     *
     * @throws \InvalidArgumentException for an empty target
     */
    public function refresh(?string $target = null): self
    {
        if ('' === $target) {
            throw new \InvalidArgumentException('The target of a refresh is the id of an element, and an empty id has no element. Give no target to refresh the component of Streams::toComponent() or the page.');
        }

        $this->streams->add($this->topic, null !== $target ? new TurboStream(TurboStream::REFRESH, $target) : $this->own());

        return $this;
    }

    /**
     * Shows a toast in each browser, in its `phem-toast` element, as Phem\Reply::toast() does in
     * the browser of an event: `->toast('Ana moved PHEM-12 to Review', title: 'Board')`. The
     * toast shows after the refreshes of the same request, also on other topics. The streams of
     * Streams::toComponent() show it only in the pages with an instance of the component (of its
     * key) after these refreshes.
     *
     * The browser that sent the event of the request does not show it: it gets its own reply.
     * With `$toSender`, it shows it too. The same toast goes to all the viewers: do not push data
     * for one user only.
     *
     * @param ToastType|null             $type     a type, or null for a toast with no type
     * @param int|null                   $duration the time on the screen in ms, `0` to keep the
     *                                             toast until its close button, or null for the
     *                                             `duration` value of the controller
     * @param string|null                $title    a short title above the message
     * @param string|null                $id       a toast with the id of a toast on the screen
     *                                             updates it
     * @param string|null                $action   the label of an action button, for the `onCall`
     *                                             handler around the toasts of the page
     * @param array<string, scalar|null> $data     the fields of the toast, and the data of its action
     * @param string|null                $anchor   the `id` of an element of the page: the toast
     *                                             shows next to it
     * @param string|null                $viewport the `name` of the `phem-toast` element that
     *                                             shows the toast
     * @param bool                       $toSender the browser that sent the event shows it too
     *
     * @throws \InvalidArgumentException for an empty message, an empty title (id, action, anchor,
     *                                   viewport), data that is not a map of scalars, a duration
     *                                   out of range, or a toast that JSON cannot encode
     */
    public function toast(
        string $message,
        ?ToastType $type = null,
        ?int $duration = null,
        ?string $title = null,
        ?string $id = null,
        ?string $action = null,
        array $data = [],
        ?string $anchor = null,
        ?string $viewport = null,
        bool $toSender = false,
    ): self {
        $toast = Toast::create($message, $type, $duration, $title, $id, $action, $data, $anchor, $viewport);
        $targets = null !== $this->key ? $this->instances() : null;

        $this->streams->toast($this->topic, $targets, $toast, $toSender);

        return $this;
    }

    /**
     * The refresh with no target: the instances of the component, or the content of the page.
     */
    private function own(): TurboStream
    {
        if (null === $this->key) {
            return new TurboStream(TurboStream::REFRESH, null);
        }

        return new TurboStream(TurboStream::REFRESH, $this->instances(), many: true);
    }

    /**
     * The CSS selector of the instances of the key of Streams::toComponent().
     */
    private function instances(): string
    {
        return '['.BroadcastKeys::ATTRIBUTE.'~="'.$this->key.'"]';
    }

    private function add(string $action, string $target, Node $markup, bool $morph = false): self
    {
        // A push that changes its target in place gets the same stable ids each time, so a morph
        // matches the elements of the push before. A push that adds markup gets new ones.
        $scope = \in_array($action, ['replace', 'update'], true) ? 'push:'.$target : null;

        $this->streams->add($this->topic, new TurboStream($action, $target, $this->streams->render($markup, $scope), $morph));

        return $this;
    }
}
