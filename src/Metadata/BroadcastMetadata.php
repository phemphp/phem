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
use Phem\Attribute\BroadcastKey;

/**
 * The #[Broadcast] and #[BroadcastKey] attributes of the pages, the components and their handlers.
 */
final class BroadcastMetadata
{
    /**
     * @var array<string, bool>
     */
    private array $broadcasts = [];

    /**
     * @var array<string, list<string>>
     */
    private array $broadcastHandlers = [];

    /**
     * @var array<string, bool>
     */
    private array $receivesOnly = [];

    /**
     * @var array<string, array<string, ?\ReflectionType>> name => key prop => type
     */
    private array $broadcastKeys = [];

    /**
     * @var array<string, array<class-string, list<string>>>
     */
    private array $entityBroadcasts = [];

    public function __construct(private readonly ComponentMetadata $components = new ComponentMetadata())
    {
    }

    /**
     * Whether a page or a component gets the streams of other requests: it has #[Broadcast], or a
     * class component has #[Broadcast] on a handler method (see Phem\Attribute\Broadcast).
     *
     * @throws \LogicException when a handler method has #[Broadcast], and its class is not a component
     * @throws \LogicException when #[Broadcast(handlers: false)] is not on a class component, or
     *                         a handler method has #[Broadcast] too
     */
    public function broadcasts(string $name): bool
    {
        if (isset($this->broadcasts[$name])) {
            return $this->broadcasts[$name];
        }

        $reflection = ReflectedName::of($name);
        if (null === $reflection) {
            return $this->broadcasts[$name] = false;
        }

        // Before the attribute of the class: no handler refreshes a page with #[Broadcast].
        $handlers = $reflection instanceof \ReflectionClass ? $this->broadcastHandlers($reflection->getName()) : [];
        if ([] !== $handlers && !$this->components->isComponent($name)) {
            throw new \LogicException(\sprintf('The method "%s::%s()" has #[Broadcast], but "%s" is not a component: only a handler of a class component refreshes its component. Put #[Broadcast] on the page itself.', $name, $handlers[0], $name));
        }

        $attribute = $reflection->getAttributes(Broadcast::class)[0] ?? null;
        $this->receivesOnly[$name] = null !== $attribute && !self::refreshesAfterHandlers($attribute->getArguments());
        if ($this->receivesOnly[$name]) {
            if (!$reflection instanceof \ReflectionClass || !$this->components->isComponent($name)) {
                throw new \LogicException(\sprintf('"%s" has #[Broadcast(handlers: false)], but it is not a class component: only the handlers of a class component refresh it. Use #[Broadcast].', $name));
            }

            if ([] !== $handlers) {
                throw new \LogicException(\sprintf('"%s" has #[Broadcast(handlers: false)], so no handler refreshes it, but its method "%s()" has #[Broadcast]. Remove #[Broadcast] from the method, or use #[Broadcast] on the class with no "handlers" argument.', $name, $handlers[0]));
            }
        }

        return $this->broadcasts[$name] = [] !== $handlers || null !== $attribute;
    }

    /**
     * Whether a class component has #[Broadcast(handlers: false)]: it gets the streams of other
     * requests, and its handlers do not refresh it (see Phem\Handler\BroadcastMiddleware).
     *
     * @throws \LogicException when #[Broadcast] is not correct (see broadcasts())
     */
    public function receivesOnly(string $name): bool
    {
        if (!$this->broadcasts($name)) {
            return false;
        }

        return $this->receivesOnly[$name];
    }

    /**
     * The props of a component with #[BroadcastKey], in their order: its properties, or the
     * parameters of a function component.
     *
     * @return list<string>
     */
    public function broadcastKeys(string $name): array
    {
        return array_keys($this->broadcastKeyTypes($name));
    }

    /**
     * The props of a component with #[BroadcastKey], with their types (see broadcastKeys()).
     *
     * @return array<string, ?\ReflectionType>
     */
    public function broadcastKeyTypes(string $name): array
    {
        if (isset($this->broadcastKeys[$name])) {
            return $this->broadcastKeys[$name];
        }

        $reflection = ReflectedName::of($name);
        $members = match (true) {
            $reflection instanceof \ReflectionClass => $reflection->getProperties(),
            $reflection instanceof \ReflectionFunction => $reflection->getParameters(),
            default => [],
        };

        $keys = [];
        foreach ($members as $member) {
            if ([] !== $member->getAttributes(BroadcastKey::class)) {
                $keys[$member->getName()] = $member->getType();
            }
        }

        return $this->broadcastKeys[$name] = $keys;
    }

    /**
     * The entities of #[Broadcast(on: ...)] of a page or a component, with the fields that
     * refresh it after an update (see Phem\Attribute\Broadcast::entities()).
     *
     * @return array<class-string, list<string>>
     *
     * @throws \LogicException when a class of `on` does not exist
     */
    public function entityBroadcasts(string $name): array
    {
        return $this->entityBroadcasts[$name] ??= AttributeEntities::of($name, Broadcast::class);
    }

    /**
     * The handler methods of a class with #[Broadcast]: only they refresh the component (see
     * Phem\Handler\BroadcastMiddleware).
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public function broadcastHandlers(string $class): array
    {
        if (isset($this->broadcastHandlers[$class])) {
            return $this->broadcastHandlers[$class];
        }

        $methods = [];
        foreach ((new \ReflectionClass($class))->getMethods() as $method) {
            if ($this->handlerBroadcasts($method)) {
                $methods[] = $method->getName();
            }
        }

        return $this->broadcastHandlers[$class] = $methods;
    }

    /**
     * Whether a handler (a method, or a closure of render()) has #[Broadcast]: it refreshes its
     * class component in the other browsers (see Phem\Handler\BroadcastMiddleware).
     *
     * @throws \LogicException when it has #[Broadcast(handlers: false)]: only a class component has this argument
     * @throws \LogicException when it has #[Broadcast(on: ...)]: only a page or a component has this argument
     */
    public function handlerBroadcasts(\ReflectionFunctionAbstract $handler): bool
    {
        $attribute = $handler->getAttributes(Broadcast::class)[0] ?? null;
        if (null === $attribute) {
            return false;
        }

        $arguments = $attribute->getArguments();
        if (\array_key_exists('on', $arguments) || \array_key_exists(0, $arguments)) {
            throw new \LogicException(\sprintf('%s has #[Broadcast(on: ...)]: only a page or a component can have the "on" argument. Put it on the class.', self::handlerName($handler)));
        }

        if (!self::refreshesAfterHandlers($arguments)) {
            throw new \LogicException(\sprintf('%s has #[Broadcast(handlers: false)]: only a class component can have the "handlers" argument. Remove #[Broadcast] from it, so it does not refresh the component.', self::handlerName($handler)));
        }

        return true;
    }

    /**
     * The name of a handler for an error: a method, or a closure of render().
     */
    private static function handlerName(\ReflectionFunctionAbstract $handler): string
    {
        return $handler instanceof \ReflectionMethod ? \sprintf('The method "%s::%s()"', $handler->class, $handler->getName()) : \sprintf('A handler closure of "%s"', $handler->getClosureScopeClass()?->getName() ?? $handler->getName());
    }

    /**
     * The "handlers" argument of a #[Broadcast], from the arguments of the attribute, with no
     * instance of it.
     *
     * @param array<array-key, mixed> $arguments
     */
    private static function refreshesAfterHandlers(array $arguments): bool
    {
        return false !== ($arguments['handlers'] ?? $arguments[1] ?? true);
    }
}
