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

namespace Phem\Test\Internal;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Phem\Handler\ObjectIdentifier;
use Phem\Path\EntityFinder;

/**
 * Finds the entities of the props of a mounted component again, after the reset of the services
 * before an event. The reset clears the entity managers, and a handler must get managed entities,
 * as in a request.
 *
 * @internal
 */
final class EntityProps
{
    public function __construct(
        private readonly ?ObjectIdentifier $identifier = null,
        private readonly ?EntityFinder $finder = null,
    ) {
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed> the props, with each entity found again by its identifier
     */
    public function reload(array $props): array
    {
        if (null === $this->identifier || null === $this->finder) {
            return $props;
        }

        return array_map($this->value(...), $props);
    }

    private function value(mixed $value): mixed
    {
        // A list of entities (for example a prop `array $tags`).
        if (\is_array($value)) {
            return array_map($this->value(...), $value);
        }

        // A Doctrine collection of entities (for example a prop `Collection $tags`).
        if ($value instanceof Collection) {
            return new ArrayCollection(array_map($this->value(...), $value->toArray()));
        }

        if (!\is_object($value) || null === $this->identifier || null === $this->finder || !$this->finder->supports($value::class)) {
            return $value;
        }

        $id = $this->identifier->identify($value);

        // Not an entity, or a new entity that has no identifier yet.
        if (null === $id || [] === $id || \in_array(null, $id, true)) {
            return $value;
        }

        // An entity that the test removed stays as it is.
        return $this->finder->find($value::class, $id) ?? $value;
    }
}
