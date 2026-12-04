<?php

/*
 * This file is a copy of tales-from-a-dev/tailwind-merge-php v0.5.1
 * (https://github.com/tales-from-a-dev/tailwind-merge-php). Phem changed the namespace.
 *
 * (c) Sandro Gehri <sandrogehri@gmail.com>
 * (c) Tales from a Dev <romain@talesfroma.dev>
 *
 * For the full copyright and license information, please view the LICENSE file in
 * src/Dom/TailwindMerge (MIT).
 */

declare(strict_types=1);

namespace Phem\Dom\TailwindMerge\ValueObjects;

/**
 * @internal
 */
final class ClassPartObject
{
    /**
     * @param array<array-key, ClassPartObject>      $nextPart
     * @param array<array-key, ClassValidatorObject> $validators
     */
    public function __construct(
        public array $nextPart = [],
        public array $validators = [],
        public ?string $classGroupId = null,
    ) {
    }
}
