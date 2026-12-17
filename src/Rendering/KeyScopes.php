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

namespace Phem\Rendering;

/**
 * The keyed elements that a markup renders now (`<li key={{ todo.id }}>`): a component in one of
 * them, with no key of its own, gets the keys in its fiber id. So it keeps its fiber, its state
 * and its element with its item when an item before it goes away, and the morph never moves it
 * into another item.
 *
 * Each keyed element has a site: the place of the element in the templates (or the template
 * component of a keyed tag). Two lists of one component with the same keys keep their fibers
 * apart.
 */
final class KeyScopes
{
    /**
     * @var list<array{Fiber|null, string, string|null}> the fiber whose markup renders the keyed
     *                                                   element, the site, and the key (null: no key)
     */
    private array $scopes = [];

    /**
     * A keyed element of the markup of the fiber starts. A null key opens a scope with no key,
     * so that close() stays in pair.
     */
    public function open(?Fiber $fiber, string $site, mixed $key): void
    {
        $this->scopes[] = [$fiber, $site, null === $key ? null : (string) $key];
    }

    /**
     * The last keyed element ends.
     */
    public function close(): void
    {
        array_pop($this->scopes);
    }

    /**
     * The sites and the keys of the keyed elements around a component that the markup of the
     * fiber renders now, from the outer one: `''` when it renders none.
     */
    public function of(Fiber $fiber): string
    {
        $keys = [];
        foreach ($this->scopes as [$owner, $site, $key]) {
            if ($owner === $fiber && null !== $key) {
                $keys[] = $site.':'.$key;
            }
        }

        return implode('/', $keys);
    }

    /**
     * The number of the open scopes: give it back to restore() after a render that can throw.
     */
    public function depth(): int
    {
        return \count($this->scopes);
    }

    /**
     * Closes the scopes that opened after the depth: the ones of a render that threw.
     */
    public function restore(int $depth): void
    {
        array_splice($this->scopes, $depth);
    }

    public function reset(): void
    {
        $this->scopes = [];
    }
}
