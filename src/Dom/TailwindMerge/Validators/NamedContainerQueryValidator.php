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

namespace Phem\Dom\TailwindMerge\Validators;

/**
 * @internal
 */
final class NamedContainerQueryValidator implements ValidatorInterface
{
    public static function validate(string $value): bool
    {
        if (!str_starts_with($value, '@container')) {
            return false;
        }

        $rest = substr($value, 10);

        return (str_starts_with($rest, '/') && isset($rest[1]))
            || (str_starts_with($rest, '-size/') && isset($rest[6]))
            || (str_starts_with($rest, '-normal/') && isset($rest[8]));
    }
}
