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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Phem\Stream\EntityChange;

/**
 * The changes of the watched entities in a flush of the Doctrine ORM: the updates and the
 * deletes in onFlush, and the inserts after the flush, with their new identifiers (see
 * EntityBroadcastListener and CachePurgeListener).
 */
final class EntityChanges
{
    /**
     * The updates and the deletes of a flush, and the inserted entities. Call it in onFlush: a
     * delete has its identifier only before the SQL.
     *
     * @param \Closure(object): bool $watches whether an entity is watched
     *
     * @return array{0: list<EntityChange>, 1: list<object>} the changes, and the inserted entities (see ofInserts())
     */
    public function ofFlush(EntityManagerInterface $manager, \Closure $watches): array
    {
        $uow = $manager->getUnitOfWork();

        // The changed fields of each updated entity, with its changed collections.
        $updates = [];
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($watches($entity)) {
                $updates[spl_object_id($entity)] = [$entity, array_keys($uow->getEntityChangeSet($entity))];
            }
        }

        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $owner = $collection->getOwner();
            if (null !== $owner && $watches($owner) && !$uow->isScheduledForInsert($owner) && !$uow->isScheduledForDelete($owner)) {
                $updates[spl_object_id($owner)] ??= [$owner, []];
                $updates[spl_object_id($owner)][1][] = self::field($collection);
            }
        }

        $changes = [];
        foreach ($updates as [$entity, $fields]) {
            $changes[] = new EntityChange($entity, true, $fields, $this->related($manager, $entity, $uow->getEntityChangeSet($entity)));
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($watches($entity)) {
                $changes[] = new EntityChange($entity, related: $this->related($manager, $entity));
            }
        }

        $inserted = array_values(array_filter($uow->getScheduledEntityInsertions(), $watches));

        return [$changes, $inserted];
    }

    /**
     * The inserts of a flush. Call it after the flush: an insert has its identifier only after
     * the SQL.
     *
     * @param list<object> $inserted
     *
     * @return list<EntityChange>
     */
    public function ofInserts(EntityManagerInterface $manager, array $inserted): array
    {
        return array_map(fn (object $entity): EntityChange => new EntityChange($entity, related: $this->related($manager, $entity)), $inserted);
    }

    /**
     * The entities of the to-one associations of an entity, and the old entity of a changed
     * association.
     *
     * @param array<string, mixed> $changes the change set of an update: [old, new] for a field or a to-one association
     *
     * @return list<object>
     */
    private function related(EntityManagerInterface $manager, object $entity, array $changes = []): array
    {
        $metadata = $manager->getClassMetadata($entity::class);

        $related = [];
        foreach (array_keys($metadata->getAssociationMappings()) as $field) {
            if (!$metadata->isSingleValuedAssociation($field)) {
                continue;
            }

            $old = \is_array($changes[$field] ?? null) ? $changes[$field][0] ?? null : null;

            foreach ([$metadata->getFieldValue($entity, $field), $old] as $value) {
                if (\is_object($value) && !self::isNew($manager, $value) && !\in_array($value, $related, true)) {
                    $related[] = $value;
                }
            }
        }

        return $related;
    }

    /**
     * Whether the entity has no identifier yet: an insert of this flush, before the SQL.
     */
    private static function isNew(EntityManagerInterface $manager, object $entity): bool
    {
        return [] === $manager->getClassMetadata($entity::class)->getIdentifierValues($entity);
    }

    /**
     * The field of a collection in its owner.
     *
     * @param PersistentCollection<array-key, object> $collection
     */
    private static function field(PersistentCollection $collection): string
    {
        // An array in ORM 2, an AssociationMapping with array access in ORM 3.
        return $collection->getMapping()['fieldName'];
    }
}
