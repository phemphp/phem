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

namespace Phem\State;

use Phem\State\Type\BackedEnumType;
use Phem\State\Type\ObjectType;
use Phem\State\Type\StateValueType;

/**
 * The types that keep a value of PHP as a JSON value (see StateType): the first one that supports
 * a type keeps its values.
 */
final class StateTypes
{
    /**
     * @var iterable<StateType>
     */
    private readonly iterable $types;

    /**
     * @param iterable<StateType>|null $types null for the types of Phem: StateValue, backed enum and object
     */
    public function __construct(?iterable $types = null)
    {
        $this->types = $types ?? [new StateValueType(), new BackedEnumType(), new ObjectType()];
    }

    /**
     * The StateType of a property or of a parameter, or null for a value that JSON keeps as it is.
     */
    public function of(?\ReflectionType $type): ?StateType
    {
        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        foreach ($this->types as $candidate) {
            if ($candidate->supports($type)) {
                return $candidate;
            }
        }

        return null;
    }
}
