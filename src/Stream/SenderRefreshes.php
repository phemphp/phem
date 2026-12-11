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

use Phem\Rendering\Tree;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The refreshes that the handlers of an event push with the token of the event (see SenderToken),
 * and their targets in the page of the event. The event renders these targets with all the
 * components in them, as the refresh would: the browser that sent the event gets them in the
 * answer, and does not send the refresh again (see Phem\Rendering\EventRenderer).
 *
 * A refresh of a target id, and a refresh after the handlers, stay for the browser to send.
 */
final class SenderRefreshes implements ResetInterface
{
    /** @var array<string, true> the `targets` selectors of the refreshes of components */
    private array $selectors = [];
    /** @var array<string, true> the topics of the refreshes of the content of pages */
    private array $pages = [];

    public function __construct(
        private readonly Topics $topics = new Topics(),
        private readonly BroadcastKeys $keys = new BroadcastKeys(),
    ) {
    }

    /**
     * @internal see Streams::add()
     */
    public function add(string $topic, TurboStream $stream): void
    {
        if (TurboStream::REFRESH !== $stream->action) {
            return;
        }

        if (null === $stream->target) {
            $this->pages[$topic] = true;
        } elseif ($stream->many) {
            $this->selectors[$stream->target] = true;
        }
    }

    /**
     * Takes the refreshes of the event: the ids of the fibers of the last pass that they render
     * again, the instances of a refreshed component, or all the fibers of a refreshed page.
     *
     * @return list<string>
     */
    public function takeStale(Tree $tree): array
    {
        if ([] === $this->selectors && [] === $this->pages) {
            return [];
        }

        $page = [] !== $this->pages && [] !== array_intersect_key($this->pages, array_flip($this->topics->ofPage($tree->page, $tree->values, [], $tree->props)));
        $selectors = $this->selectors;
        $this->reset();

        $stale = [];
        foreach ($tree->rendered() as $fiber) {
            if ($page && null === $fiber->parent) {
                $stale[] = $fiber->id;
                continue;
            }

            foreach ($this->keys->ofFiber($fiber) as $key) {
                if (isset($selectors[BroadcastKeys::selector($key)])) {
                    $stale[] = $fiber->id;
                    break;
                }
            }
        }

        return $stale;
    }

    public function reset(): void
    {
        $this->selectors = [];
        $this->pages = [];
    }
}
