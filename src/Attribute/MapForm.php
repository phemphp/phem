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
 * Maps the form fields of an event to an object, and gives it to a parameter of the handler:
 * `public function addClosed(#[MapForm] ClosedDates $dates): void`. When the object is not valid,
 * the handler does not run. Map to a class for the form (a DTO), not to an entity: the browser can
 * send any field, not only the fields of the form.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapForm implements MappedArgument
{
    /**
     * @param string|null          $name                 the prefix of the fields: `dates` maps the
     *                                                   fields `dates[from]` and `dates[to]`. Null
     *                                                   maps all the fields
     * @param list<string>         $validationGroups     the groups of the Validator. No group is
     *                                                   the default group
     * @param array<string, mixed> $serializationContext the context of the Serializer
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly array $validationGroups = [],
        public readonly array $serializationContext = [],
    ) {
    }
}
