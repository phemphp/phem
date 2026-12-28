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

use Phem\Binding\ComponentName;
use Phem\Dom\Attributes;
use Phem\Metadata\CacheMetadata;
use Phem\Metadata\ComponentMetadata;
use Phem\Metadata\StateMetadata;
use Phem\Root;
use Phem\State\PersistedState;
use Phem\State\StateAccessor;

/**
 * Connects a persistent fiber (`#[Component(persistent: true)]`) to PersistedState during a
 * render: a new fiber starts from the state that the browser sent with the visit, and the element
 * of the fiber gets its identity and its signed state.
 *
 * @internal
 */
final class PersistentLayout
{
    public const ATTRIBUTE = 'data-phem-persist';
    public const STATE_ATTRIBUTE = 'data-phem-persist-state';

    public function __construct(
        private readonly PersistedState $persisted,
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly CacheMetadata $caches = new CacheMetadata(),
        private readonly ComponentMetadata $components = new ComponentMetadata(),
        private readonly StateMetadata $states = new StateMetadata(),
    ) {
    }

    /**
     * The state that the browser sent for a new fiber of this class and key, one time only (see
     * Tree::takePersisted()). An empty state gives null: mount() runs, as for a component with no
     * state in an event (see StateAccessor::snapshot()).
     *
     * @return array<string, mixed>|null
     */
    public function restored(Tree $tree, string $fqcn, ?string $key): ?array
    {
        if (!$this->components->persistent($fqcn) || !$this->keepsState($fqcn)) {
            return null;
        }

        $state = $tree->takePersisted(PersistedState::identity($fqcn, $key));

        return [] !== $state ? $state : null;
    }

    /**
     * Sets the attributes of a persistent fiber after its render (Fiber::$persist), and returns
     * the text that goes into the hash of its own HTML: the JSON of its state. So an event that
     * changes only the state sends the element with its new attributes. Another fiber gets ''.
     *
     * @throws \LogicException when the persistent fiber is not inside the `<Root>` of the page
     */
    public function mark(Tree $tree, Fiber $fiber): string
    {
        if ($tree->detached || '' === $tree->page || !$this->components->persistent($fiber->fqcn)) {
            return '';
        }

        if (!self::insideRoot($fiber)) {
            throw new \LogicException(\sprintf('<%1$s> is persistent, but it renders outside the <Root> of the page "%2$s". The browser keeps the element of a persistent component between the visits, inside the <Root>: put `persistent` on a layout component inside `<Root>`, not on the document or on a component around it.', ComponentName::short($fiber->fqcn), $tree->page));
        }

        $identity = PersistedState::identity($fiber->fqcn, $fiber->key);
        $fiber->persist = ' '.Attributes::attr(self::ATTRIBUTE, $identity);
        $tree->persistent = true;

        if (null === $fiber->instance || !$this->keepsState($fiber->fqcn)) {
            return '';
        }

        $state = $this->state->export($fiber->instance);
        if ([] === $state) {
            return '';
        }

        // A shared cache gives the same response to all the visitors: no state of one of them.
        if (null === $this->caches->cache($tree->page)) {
            $fiber->persist .= ' '.Attributes::attr(self::STATE_ATTRIBUTE, $this->persisted->encode($identity, $state));
        }

        // Not the time of the signature: a render with the same state does not send the element.
        return "\n<!--phem-persist ".json_encode($state, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR).'-->';
    }

    /**
     * A component with a feed starts again on each visit: mount() adds the first items, and the
     * request of a visit has no items (see Phem\Feed).
     */
    private function keepsState(string $fqcn): bool
    {
        return !class_exists($fqcn) || [] === $this->states->feedProperties($fqcn);
    }

    private static function insideRoot(Fiber $fiber): bool
    {
        for ($p = $fiber->parent; null !== $p; $p = $p->parent) {
            if (Root::class === $p->fqcn) {
                return true;
            }
        }

        return false;
    }
}
