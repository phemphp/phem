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

namespace Phem\Listener;

/**
 * An event that a handler dispatched (see HeardEvents): the object, and the names that the
 * EventDispatcher gave it. A message of a Messenger bus has no name.
 *
 * @internal
 */
final class HeardEvent
{
    /**
     * @param list<string> $names
     */
    public function __construct(
        public readonly object $event,
        private array $names = [],
    ) {
    }

    /**
     * Adds a name of the EventDispatcher: the same object can come from two dispatches.
     */
    public function addName(string $name): void
    {
        if (!\in_array($name, $this->names, true)) {
            $this->names[] = $name;
        }
    }

    /**
     * Whether an #[On] hears it: an object of the type, or a dispatch with the name.
     */
    public function matches(string $event): bool
    {
        return \in_array($event, $this->names, true) || is_a($this->event, $event);
    }

    /**
     * The fingerprints of all the names that an #[On] can hear it with: its names, its class, and
     * its parents and interfaces. The browser keeps them for a load that runs now (see
     * Phem\State\JoinedState), and does not see the names.
     *
     * @return list<string>
     */
    public function fingerprints(): array
    {
        $names = [...$this->names, $this->event::class, ...class_parents($this->event), ...class_implements($this->event)];

        return array_map(self::fingerprint(...), array_values(array_unique($names)));
    }

    /**
     * The fingerprint of the event of an #[On].
     */
    public static function fingerprint(string $event): string
    {
        return hash('xxh3', $event);
    }

    /**
     * The class of the event and its names, for an error.
     */
    public function describe(): string
    {
        $names = array_values(array_diff($this->names, [$this->event::class]));

        return [] === $names ? $this->event::class : \sprintf('%s ("%s")', $this->event::class, implode('", "', $names));
    }
}
