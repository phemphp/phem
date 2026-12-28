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
use Phem\Cache\CachePurge;
use Phem\Cache\CacheTargets;
use Phem\Stream\EntityChange;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Purges the cache tags of the pages with #[Cache] after each flush of the Doctrine ORM that
 * inserts, updates or deletes their entities (see Phem\Cache\CacheTargets). The purge goes at
 * the end of the request (see CachePurge). A flush in the push refresh of a browser also
 * changes the data, so it purges too.
 */
final class CachePurgeListener implements ResetInterface
{
    /**
     * @var array<int, list<array{0: list<string>, 1: list<object>}>> entity manager => its flushes: [tags, inserted entities]
     */
    private array $flushes = [];
    private bool $checked = false;

    public function __construct(
        private readonly CacheTargets $targets,
        private readonly CachePurge $purge,
        private readonly EntityOnCheck $check,
        private readonly EntityChanges $changes = new EntityChanges(),
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $this->check();

        $manager = $args->getObjectManager();
        [$changes, $inserted] = $this->changes->ofFlush($manager, $this->targets->watches(...));

        $this->flushes[spl_object_id($manager)][] = [$this->tags($changes), $inserted];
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

        if (null === $flush) {
            return;
        }

        [$tags, $inserted] = $flush;

        $this->purge->add($tags);
        $this->purge->add($this->tags($this->changes->ofInserts($manager, $inserted)));
    }

    public function reset(): void
    {
        $this->flushes = [];
    }

    /**
     * @param list<EntityChange> $changes
     *
     * @return list<string>
     */
    private function tags(array $changes): array
    {
        $tags = [];
        foreach ($changes as $change) {
            // Appends: a copy of the list for each entity takes a time in the square of a large flush.
            array_push($tags, ...$this->targets->of($change));
        }

        return $tags;
    }

    /**
     * The classes and the fields of #[Cache(on: ...)] are entities and their fields, once.
     *
     * @throws \LogicException when a class is not an entity, has no such field, or the field is the inverse side of an association
     */
    private function check(): void
    {
        if ($this->checked) {
            return;
        }

        $this->check->check($this->targets->entities(), 'Cache');
        $this->checked = true;
    }
}
