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

use Phem\Attribute\On;
use Phem\Attribute\Streamed;
use Phem\Metadata\ComponentMetadata;

/**
 * The #[On] attributes of a class component (see Phem\Attribute\On): the ones of the class
 * first, then the ones of its methods, in their order.
 */
final class ListenerMetadata
{
    /**
     * @var array<string, list<Listener>>
     */
    private array $listeners = [];

    public function __construct(
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    /**
     * @param string $component a class component or a function component
     *
     * @return list<Listener>
     *
     * @throws \LogicException for an #[On] with no event, on a method that is not public, is
     *                         static, or has #[Streamed], or on a component that would render
     *                         the same HTML again (a function component, or a class component
     *                         whose mount() does not run at each render)
     */
    public function of(string $component): array
    {
        if (isset($this->listeners[$component])) {
            return $this->listeners[$component];
        }

        $reflection = match (true) {
            class_exists($component) => new \ReflectionClass($component),
            \function_exists($component) => new \ReflectionFunction($component),
            default => null,
        };

        if (null === $reflection) {
            return $this->listeners[$component] = [];
        }

        if ($reflection instanceof \ReflectionFunction) {
            if ([] !== $reflection->getAttributes(On::class)) {
                throw new \LogicException(\sprintf('The component "%s()" has #[On], but a function component renders the same HTML with the same props. Put #[On] on a method of a class component that changes its state, or on a class component that loads its data in mount() and has no #[State].', $reflection->getName()));
            }

            return $this->listeners[$component] = [];
        }

        $listeners = self::attributes($reflection, null);
        if ([] !== $listeners && !$this->metadata->mountsEachRender($reflection->getName())) {
            throw new \LogicException(\sprintf('The component "%s" has #[On], so it renders again on the event, but its mount() does not run again: it has #[State], a feed, or no mount(). Put #[On] on a method that changes the state instead.', $reflection->getName()));
        }

        foreach ($reflection->getMethods() as $method) {
            $own = self::attributes($method, $method->getName());
            if ([] === $own) {
                continue;
            }

            self::check($method);
            array_push($listeners, ...$own);
        }

        return $this->listeners[$component] = $listeners;
    }

    /**
     * The events that a component listens to, once each.
     *
     * @return list<string>
     */
    public function events(string $component): array
    {
        return array_values(array_unique(array_map(static fn (Listener $l): string => $l->event, $this->of($component))));
    }

    /**
     * @param \ReflectionClass<object>|\ReflectionMethod $reflection
     *
     * @return list<Listener>
     */
    private static function attributes(\ReflectionClass|\ReflectionMethod $reflection, ?string $method): array
    {
        $listeners = [];
        foreach ($reflection->getAttributes(On::class) as $attribute) {
            $event = $attribute->newInstance()->event;
            if ('' === trim($event)) {
                throw new \LogicException(\sprintf('%s has an #[On] with no event: give the class of the event, as #[On(CartChanged::class)].', self::name($reflection)));
            }

            $listeners[] = new Listener(ltrim($event, '\\'), $method);
        }

        return $listeners;
    }

    private static function check(\ReflectionMethod $method): void
    {
        if (!$method->isPublic() || $method->isStatic()) {
            throw new \LogicException(\sprintf('%s has #[On], so Phem calls it on the component: make it public and not static.', self::name($method)));
        }

        if ([] !== $method->getAttributes(Streamed::class)) {
            throw new \LogicException(\sprintf('%s has #[On] and #[Streamed]: a listener runs after the handlers, when the answer does not stream. Remove #[Streamed].', self::name($method)));
        }
    }

    /**
     * @param \ReflectionClass<object>|\ReflectionMethod $reflection
     */
    private static function name(\ReflectionClass|\ReflectionMethod $reflection): string
    {
        return $reflection instanceof \ReflectionMethod ? \sprintf('The method "%s::%s()"', $reflection->class, $reflection->getName()) : \sprintf('The component "%s"', $reflection->getName());
    }
}
