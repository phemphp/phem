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

namespace Phem\Attribute;

/**
 * Maps the detail of a `phem:call` event (onCall) to an object, and gives it to a parameter of
 * the handler: `public function move(#[MapDetail] MoveCard $move): void`. The Serializer keeps the
 * JSON types, and the Validator checks the object. Map to a class for the detail (a DTO), not to
 * an entity: the browser builds the detail, so it can send any value. When the detail is not
 * valid, the handler does not run, and the event gets a 400 (see Phem\Detail\InvalidDetail).
 * A call in the markup can't give it an argument.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapDetail implements MappedArgument
{
    /**
     * @param list<string>         $validationGroups     the groups of the Validator. No group is
     *                                                   the default group
     * @param array<string, mixed> $serializationContext the context of the Serializer
     */
    public function __construct(
        public readonly array $validationGroups = [],
        public readonly array $serializationContext = [],
    ) {
    }
}
