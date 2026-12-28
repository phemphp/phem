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

namespace Phem\Metadata;

use Phem\Attribute\Broadcast;
use Phem\Attribute\Cache;

/**
 * The entities of the `on` argument of a #[Broadcast] or #[Cache] attribute (see EntitiesOn).
 *
 * @internal
 */
final class AttributeEntities
{
    /**
     * The entities of a page or a component, with their fields.
     *
     * @param class-string<Broadcast|Cache> $attribute
     *
     * @return array<class-string, list<string>>
     *
     * @throws \LogicException when a class of `on` does not exist
     */
    public static function of(string $name, string $attribute): array
    {
        $instance = (ReflectedName::of($name)?->getAttributes($attribute)[0] ?? null)?->newInstance();
        $short = substr($attribute, strrpos($attribute, '\\') + 1);

        $entities = [];
        foreach ($instance?->entities() ?? [] as $class => $fields) {
            if (!class_exists($class) && !interface_exists($class)) {
                throw new \LogicException(\sprintf('"%s" has #[%s(on: ...)] with the class "%s", which does not exist.', $name, $short, $class));
            }

            $entities[$class] = $fields;
        }

        return $entities;
    }
}
