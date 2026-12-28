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

namespace Phem\Doctrine;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Phem\Stream\EntityChange;
use Phem\Stream\EntityRefreshes;
use Phem\Stream\PageStreams;
use Phem\Stream\SenderToken;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Refreshes the pages and the components with #[Broadcast(on: ...)] after each flush of the
 * Doctrine ORM that inserts, updates or deletes their entities (see Phem\Stream\EntityRefreshes).
 * A DQL UPDATE or DELETE, or SQL, is not in the unit of work: it refreshes nothing.
 */
final class EntityBroadcastListener implements ResetInterface
{
    /**
     * @var array<int, list<array{0: list<PageStreams>, 1: list<object>}>> entity manager => its flushes: [targets, inserted entities]
     */
    private array $flushes = [];
    private bool $checked = false;

    public function __construct(
        private readonly EntityRefreshes $refreshes,
        private readonly EntityOnCheck $check,
        private readonly SenderToken $sender = new SenderToken(),
        private readonly EntityChanges $changes = new EntityChanges(),
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $this->check();

        $manager = $args->getObjectManager();
        [$changes, $inserted] = $this->changes->ofFlush($manager, $this->refreshes->watches(...));

        $this->flushes[spl_object_id($manager)][] = [$this->targets($changes), $inserted];
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $manager = $args->getObjectManager();
        $id = spl_object_id($manager);

        // The last flush of this entity manager: a flush of its postFlush listeners ended before.
        $flush = isset($this->flushes[$id]) ? array_pop($this->flushes[$id]) : null;
        if ([] === ($this->flushes[$id] ?? null)) {
            unset($this->flushes[$id]);
        }

        if (null === $flush || $this->sender->isRefresh()) {
            return;
        }

        [$targets, $inserted] = $flush;
        $targets = [...$targets, ...$this->targets($this->changes->ofInserts($manager, $inserted))];

        foreach ($targets as $target) {
            $target->refresh();
        }
    }

    public function reset(): void
    {
        $this->flushes = [];
    }

    /**
     * @param list<EntityChange> $changes
     *
     * @return list<PageStreams>
     */
    private function targets(array $changes): array
    {
        $targets = [];
        foreach ($changes as $change) {
            // Appends: a copy of the list for each entity takes a time in the square of a large flush.
            array_push($targets, ...$this->refreshes->of($change));
        }

        return $targets;
    }

    /**
     * The classes and the fields of #[Broadcast(on: ...)] are entities and their fields, once,
     * with the entity manager of each class.
     *
     * @throws \LogicException when a class is not an entity, has no such field, or the field is the inverse side of an association
     */
    private function check(): void
    {
        if ($this->checked) {
            return;
        }

        $this->check->check($this->refreshes->entities(), 'Broadcast');
        $this->checked = true;
    }
}
