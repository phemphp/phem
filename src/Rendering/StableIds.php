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


namespace Phem\Rendering;

use Phem\Binding\ComponentName;
use Phem\Binding\PropError;
use Phem\Metadata\IdMetadata;

/**
 * Gives the #[Id] properties and parameters of a component the stable id of its fiber (see
 * Phem\Attribute\Id). The id comes from the path of the fiber, so it is the same in each request.
 */
final class StableIds
{
    public function __construct(private readonly IdMetadata $metadata = new IdMetadata())
    {
    }

    /**
     * The stable id of a fiber: a valid HTML id. It is not the fiber id (`data-phem-c`), so the
     * fiber id can change. The scope of a tree outside a page (a Twig template, a push) keeps it
     * apart from the ids of the other trees in the document.
     */
    public static function of(Fiber $fiber): string
    {
        return 'phem-'.substr(hash('xxh128', 'id:'.$fiber->idScope.$fiber->path), 0, 12);
    }

    /**
     * Sets the #[Id] properties of a class component, after its props. A prop that the parent
     * gave keeps its value.
     */
    public function assign(object $component, Fiber $fiber): void
    {
        foreach ($this->metadata->properties($component::class) as [$property, $prop]) {
            if ($prop && null !== $property->getValue($component)) {
                continue;
            }

            $property->setValue($component, self::of($fiber));
        }
    }

    /**
     * The #[Id] arguments of a function component. A value that the parent gives with the same
     * name (to the rest props) wins: a string, an int or a Stringable.
     *
     * @param array<string, mixed> $props the arguments from the props (see PropBinder::arguments())
     *
     * @return array<string, string>
     *
     * @throws PropError when the parent gives a value that is not an id
     */
    public function arguments(string $function, Fiber $fiber, array $props = []): array
    {
        $args = [];
        foreach ($this->metadata->parameters($function) as $name) {
            $given = $props[$name] ?? null;
            $args[$name] = match (true) {
                null === $given => self::of($fiber),
                \is_string($given), \is_int($given), $given instanceof \Stringable => (string) $given,
                default => throw new PropError(\sprintf('<%s> gets the id "%s" from its parent, but the value is a %s: give a string, an int or null.', ComponentName::short($function), $name, get_debug_type($given))),
            };
        }

        return $args;
    }
}
