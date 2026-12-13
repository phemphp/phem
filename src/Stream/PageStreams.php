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

/**
 * The streams to one topic (see Streams::toPage() and Streams::toComponent()). Each method takes
 * the id of the target element in the page, and returns the same object for the next stream.
 * refresh() can also take no target: the component of Streams::toComponent(), or the page.
 * `$toast` takes no target: it shows in the `phem-toast` element of the page.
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
     * The toasts of the push, in the `phem-toast` element of each page (see PageToasts):
     * `->toast->success('Ana moved PHEM-12 to Review', title: 'Board')`. A new object at each
     * read: the streams keep no reference to it.
     */
    public PageToasts $toast {
        get => new PageToasts($this->streams, $this);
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
     * The refresh with no target: the instances of the component, or the content of the page.
     */
    private function own(): TurboStream
    {
        if (null === $this->key) {
            return new TurboStream(TurboStream::REFRESH, null);
        }

        return new TurboStream(TurboStream::REFRESH, BroadcastKeys::selector($this->key), many: true);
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
