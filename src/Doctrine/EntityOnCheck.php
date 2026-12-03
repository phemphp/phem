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
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Checks the `on` argument of #[Broadcast] or #[Cache]: its classes are Doctrine entities, and
 * its fields are fields of the entity that a flush changes.
 */
final class EntityOnCheck
{
    public function __construct(
        private readonly ManagerRegistry $doctrine,
    ) {
    }

    /**
     * @param array<string, array<class-string, list<string>>> $entities  the entities of each page or component, with their fields
     * @param string                                           $attribute the short name of the attribute (`Broadcast`)
     *
     * @throws \LogicException when a class is not an entity, has no such field, or the field is the inverse side of an association
     */
    public function check(array $entities, string $attribute): void
    {
        foreach ($entities as $name => $classes) {
            foreach ($classes as $class => $fields) {
                // An interface has no mapping: its entities have their own fields.
                if (interface_exists($class)) {
                    continue;
                }

                $manager = $this->doctrine->getManagerForClass($class);
                if (!$manager instanceof EntityManagerInterface || $manager->getMetadataFactory()->isTransient($class)) {
                    throw new \LogicException(\sprintf('"%s" has #[%s(on: ...)] with the class "%s", which is not a Doctrine entity.', $name, $attribute, $class));
                }

                $metadata = $manager->getClassMetadata($class);

                foreach ($fields as $field) {
                    self::checkField($metadata, $field, $name, $attribute);
                }
            }
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @throws \LogicException when the entity has no such field, or the field is the inverse side of an association
     */
    private static function checkField(ClassMetadata $metadata, string $field, string $name, string $attribute): void
    {
        if (!$metadata->hasField($field) && !$metadata->hasAssociation($field)) {
            throw new \LogicException(\sprintf('"%s" has #[%s(on: ...)] with the field "%s" of "%s", but the entity has no such field or association.', $name, $attribute, $field, $metadata->getName()));
        }

        // A flush does not write the inverse side (mappedBy): it never changes.
        if ($metadata->hasAssociation($field) && $metadata->isAssociationInverseSide($field)) {
            throw new \LogicException(\sprintf('"%s" has #[%s(on: ...)] with the field "%s" of "%s", but it is the inverse side of an association, which a flush never changes. Put the entity of the owning side in "on" (for example its class with no fields).', $name, $attribute, $field, $metadata->getName()));
        }
    }
}
