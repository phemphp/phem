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
use Phem\Attribute\Cache;
use Phem\Attribute\Component;
use Phem\Attribute\Context;
use Phem\Attribute\Header;
use Phem\Attribute\Page;
use Phem\Attribute\Path;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Attribute\Url;
use Phem\Binding\ComponentName;
use Phem\Binding\PropError;
use Phem\Feed;
use Phem\State\StateObjects;
use Phem\State\StateValue;
use Phem\State\UrlQuery;
use Phem\Validation;

/**
 * The reflection data of the components: the parameters of a function component, the #[Prop]
 * and #[State] properties of a class component, and its #[Broadcast].
 */
final class ComponentMetadata
{
    /**
     * @var array<string, array<string, Parameter>>
     */
    private array $parameters = [];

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

    /**
     * @var array<string, array<class-string, list<string>>>
     */
    private array $entityCaches = [];

    /**
     * @var array<string, ?Cache>
     */
    private array $caches = [];

    /**
     * @var array<string, bool>
     */
    private array $components = [];

    /**
     * @var array<string, string|null>
     */
    private array $replaces = [];

    /**
     * @var array<string, bool>
     */
    private array $persistents = [];

    /**
     * @var array<string, array<string, \ReflectionProperty>>
     */
    private array $props = [];

    /**
     * @var array<string, ?\ReflectionProperty>
     */
    private array $rests = [];

    /**
     * @var array<string, array<string, string>>
     */
    private array $headers = [];

    /**
     * @var array<string, list<\ReflectionProperty>>
     */
    private array $states = [];

    /**
     * @var array<string, list<array{\ReflectionProperty, class-string<StateValue>}>>
     */
    private array $stateValues = [];

    /**
     * @var array<string, list<\ReflectionProperty>>
     */
    private array $feeds = [];

    /**
     * @var array<string, list<array{\ReflectionProperty, class-string}>>
     */
    private array $stateObjects = [];

    /**
     * @var array<string, ?\ReflectionProperty>
     */
    private array $validations = [];

    /**
     * @var array<string, array<string, ?\ReflectionType>>
     */
    private array $paths = [];

    /**
     * @var array<string, array<string, array{0: \ReflectionProperty, 1: Url}>>
     */
    private array $urls = [];

    /**
     * @var array<string, bool>
     */
    private array $mountArguments = [];

    /**
     * The parameters of a function component: its props.
     *
     * @return array<string, Parameter>
     */
    public function parameters(string $function): array
    {
        if (isset($this->parameters[$function])) {
            return $this->parameters[$function];
        }

        if (!\function_exists($function)) {
            throw new PropError(\sprintf('Component function "%s" does not exist. Run `phemc build` again.', $function));
        }

        $out = [];
        foreach ((new \ReflectionFunction($function))->getParameters() as $p) {
            $out[$p->getName()] = Parameter::fromReflection($p);
        }

        return $this->parameters[$function] = $out;
    }

    /**
     * The props of a class component: its #[Prop] properties, and the #[Path] and #[Header]
     * properties of a page. The rest prop is not in the list (see restProp()).
     *
     * @param class-string $class
     *
     * @return array<string, \ReflectionProperty>
     */
    public function props(string $class): array
    {
        if (isset($this->props[$class])) {
            return $this->props[$class];
        }

        $reflection = new \ReflectionClass($class);

        $out = [];
        $rest = null;
        foreach ($reflection->getProperties() as $p) {
            $prop = $p->getAttributes(Prop::class)[0] ?? null;
            $header = [] !== $p->getAttributes(Header::class);
            if (null === $prop && [] === $p->getAttributes(Path::class) && !$header) {
                continue;
            }

            if ($header) {
                self::checkHeader($reflection, $p);
            }

            if (!$p->isPublic() || $p->isStatic() || $p->isPromoted() || [] !== $p->getAttributes(State::class)) {
                $attribute = null !== $prop ? 'Prop' : ([] !== $p->getAttributes(Path::class) ? 'Path' : 'Header');
                throw new PropError(\sprintf('The #[%s] property "%s" of <%s> must be a prop: public, not static, not promoted, and not #[State].', $attribute, $p->getName(), ComponentName::short($class)));
            }

            if (!($prop?->newInstance()->rest ?? false)) {
                $out[$p->getName()] = $p;
                continue;
            }

            if (null !== $rest) {
                throw new PropError(\sprintf('<%s> has two rest props, "%s" and "%s". A class component has at most one.', ComponentName::short($class), $rest->getName(), $p->getName()));
            }

            if (!self::acceptsArray($p->getType())) {
                throw new PropError(\sprintf('The rest prop "%s" of <%s> gets a hash of props, so its type must accept an array.', $p->getName(), ComponentName::short($class)));
            }

            $rest = $p;
        }

        $this->rests[$class] = $rest;

        return $this->props[$class] = $out;
    }

    /**
     * The rest prop of a class component (`#[Prop(rest: true)]`): it gets the props that no
     * other prop takes, as a hash.
     *
     * @param class-string $class
     */
    public function restProp(string $class): ?\ReflectionProperty
    {
        if (!\array_key_exists($class, $this->rests)) {
            $this->props($class);
        }

        return $this->rests[$class];
    }

    /**
     * The #[State] properties of a class component: the state that the browser keeps.
     *
     * @param class-string $class
     *
     * @return list<\ReflectionProperty>
     */
    public function stateProperties(string $class): array
    {
        return $this->states[$class] ??= array_values(array_filter(
            (new \ReflectionClass($class))->getProperties(),
            static fn (\ReflectionProperty $p) => !$p->isStatic() && [] !== $p->getAttributes(State::class),
        ));
    }

    /**
     * The #[State] properties of a class component whose type is a StateValue, with the class.
     *
     * @param class-string $class
     *
     * @return list<array{\ReflectionProperty, class-string<StateValue>}>
     */
    public function stateValues(string $class): array
    {
        if (isset($this->stateValues[$class])) {
            return $this->stateValues[$class];
        }

        $out = [];
        foreach ($this->stateProperties($class) as $p) {
            $type = $p->getType();
            if ($type instanceof \ReflectionNamedType && is_subclass_of($type->getName(), StateValue::class)) {
                $out[] = [$p, $type->getName()];
            }
        }

        return $this->stateValues[$class] = $out;
    }

    /**
     * The #[State] properties of a class component whose type is a class that the Serializer
     * encodes (see Phem\State\StateObjects), with the class.
     *
     * @param class-string $class
     *
     * @return list<array{\ReflectionProperty, class-string}>
     */
    public function stateObjects(string $class): array
    {
        if (isset($this->stateObjects[$class])) {
            return $this->stateObjects[$class];
        }

        $out = [];
        foreach ($this->stateProperties($class) as $p) {
            $object = StateObjects::classOf($p->getType());
            if (null !== $object) {
                $out[] = [$p, $object];
            }
        }

        return $this->stateObjects[$class] = $out;
    }

    /**
     * The #[State] property of the type Validation of a class component (see Phem\Validation),
     * or null when the component has none.
     *
     * @param class-string $class
     *
     * @throws \LogicException when the component has more than one
     */
    public function validationProperty(string $class): ?\ReflectionProperty
    {
        if (\array_key_exists($class, $this->validations)) {
            return $this->validations[$class];
        }

        $found = array_values(array_filter($this->stateValues($class), static fn (array $v): bool => Validation::class === $v[1]));
        if (\count($found) > 1) {
            throw new \LogicException(\sprintf('<%s> has more than one #[State] property of the type Phem\Validation ("%s"). A component has at most one: it validates all its #[State] properties.', ComponentName::short($class), implode('", "', array_map(static fn (array $v): string => $v[0]->getName(), $found))));
        }

        return $this->validations[$class] = $found[0][0] ?? null;
    }

    /**
     * Whether a name is a component that is not a page: it has #[Component] and no #[Page]. An
     * abstract class is not a component.
     */
    public function isComponent(string $name): bool
    {
        if (isset($this->components[$name])) {
            return $this->components[$name];
        }

        $reflection = self::reflect($name);
        if (null === $reflection || ($reflection instanceof \ReflectionClass && $reflection->isAbstract())) {
            return $this->components[$name] = false;
        }

        return $this->components[$name] = [] !== $reflection->getAttributes(Component::class) && [] === $reflection->getAttributes(Page::class);
    }

    /**
     * The component that a component replaces (`#[Component(replaces: ...)]`), or null.
     */
    public function replaces(string $name): ?string
    {
        if (\array_key_exists($name, $this->replaces)) {
            return $this->replaces[$name];
        }

        $attribute = self::reflect($name)?->getAttributes(Component::class)[0] ?? null;
        $replaces = $attribute?->newInstance()->replaces;

        return $this->replaces[$name] = null !== $replaces ? ltrim($replaces, '\\') : null;
    }

    /**
     * Whether a component keeps its state and its element between the visits of pages that
     * render it (`#[Component(persistent: true)]`). A page is never persistent.
     */
    public function persistent(string $name): bool
    {
        if (isset($this->persistents[$name])) {
            return $this->persistents[$name];
        }

        if (!$this->isComponent($name)) {
            return $this->persistents[$name] = false;
        }

        $attribute = self::reflect($name)?->getAttributes(Component::class)[0] ?? null;

        return $this->persistents[$name] = true === $attribute?->newInstance()->persistent;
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

        $reflection = self::reflect($name);
        if (null === $reflection) {
            return $this->broadcasts[$name] = false;
        }

        // Before the attribute of the class: no handler refreshes a page with #[Broadcast].
        $handlers = $reflection instanceof \ReflectionClass ? $this->broadcastHandlers($reflection->getName()) : [];
        if ([] !== $handlers && !$this->isComponent($name)) {
            throw new \LogicException(\sprintf('The method "%s::%s()" has #[Broadcast], but "%s" is not a component: only a handler of a class component refreshes its component. Put #[Broadcast] on the page itself.', $name, $handlers[0], $name));
        }

        $attribute = $reflection->getAttributes(Broadcast::class)[0] ?? null;
        $this->receivesOnly[$name] = null !== $attribute && !self::refreshesAfterHandlers($attribute->getArguments());
        if ($this->receivesOnly[$name]) {
            if (!$reflection instanceof \ReflectionClass || !$this->isComponent($name)) {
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

        $reflection = self::reflect($name);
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
        return $this->entitiesOf($name, Broadcast::class, $this->entityBroadcasts);
    }

    /**
     * The #[Cache] attribute of a page, or null (see Phem\Attribute\Cache).
     *
     * @throws \LogicException when #[Cache] is on a component, not on a page
     */
    public function cache(string $name): ?Cache
    {
        if (\array_key_exists($name, $this->caches)) {
            return $this->caches[$name];
        }

        $attribute = self::reflect($name)?->getAttributes(Cache::class)[0] ?? null;
        if (null === $attribute) {
            return $this->caches[$name] = null;
        }

        if ($this->isComponent($name)) {
            throw new \LogicException(\sprintf('"%s" has #[Cache], but it is a component: a shared cache keeps the response of a page. Put #[Cache] on the pages that render it, and #[Broadcast(on: ...)] on the component to purge them.', $name));
        }

        return $this->caches[$name] = $attribute->newInstance();
    }

    /**
     * The entities of #[Cache(on: ...)] of a page, with the fields that purge it after an update
     * (see Phem\Attribute\Cache::entities()).
     *
     * @return array<class-string, list<string>>
     *
     * @throws \LogicException when a class of `on` does not exist, or #[Cache] is on a component
     */
    public function entityCaches(string $name): array
    {
        if (null === $this->cache($name)) {
            return [];
        }

        return $this->entitiesOf($name, Cache::class, $this->entityCaches);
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

    /**
     * Whether mount() of a class component runs each time that the component renders: the class
     * has a mount(), no #[State] property and no feed (see Phem\Feed).
     */
    public function mountsEachRender(string $class): bool
    {
        return class_exists($class) && method_exists($class, 'mount') && [] === $this->stateProperties($class) && [] === $this->feedProperties($class);
    }

    /**
     * Whether mount() of a class component has parameters: the renderer resolves them as the
     * arguments of a Symfony controller. A mount() with no parameters is a direct call.
     */
    public function mountTakesArguments(string $class): bool
    {
        return $this->mountArguments[$class] ??= class_exists($class) && method_exists($class, 'mount') && new \ReflectionMethod($class, 'mount')->getNumberOfParameters() > 0;
    }

    /**
     * The feed properties of a class component (see Phem\Feed): the public properties whose type
     * is Feed.
     *
     * @return list<\ReflectionProperty>
     *
     * @throws \LogicException when a Feed property is not public, is static, readonly or promoted, or has a Phem attribute
     */
    public function feedProperties(string $class): array
    {
        if (isset($this->feeds[$class])) {
            return $this->feeds[$class];
        }

        if (!class_exists($class)) {
            return $this->feeds[$class] = [];
        }

        $feeds = [];
        foreach (new \ReflectionClass($class)->getProperties() as $property) {
            $type = $property->getType();
            if (!$type instanceof \ReflectionNamedType || Feed::class !== $type->getName()) {
                continue;
            }

            $attributes = array_filter([State::class, Prop::class, Path::class, Header::class, Context::class], static fn (string $a): bool => [] !== $property->getAttributes($a));
            if (!$property->isPublic() || $property->isStatic() || $property->isReadOnly() || $property->isPromoted() || $type->allowsNull() || [] !== $attributes) {
                throw new \LogicException(\sprintf('The feed "%s::$%s" must be a public property with the type Feed, not static, readonly, promoted or nullable, and with no #[State], #[Prop], #[Path], #[Header] or #[Context]: Phem sets it on each new instance.', $class, $property->getName()));
            }

            $feeds[] = $property;
        }

        return $this->feeds[$class] = $feeds;
    }

    /**
     * The #[Url] properties of a class component, by query key (see Phem\Attribute\Url).
     *
     * @param class-string $class
     *
     * @return array<string, array{0: \ReflectionProperty, 1: Url}> key => the property and its attribute
     *
     * @throws \LogicException when a #[Url] property is not #[State], has a type that a query string cannot hold, has an `except` value that does not fit its type, or has the key of another property
     */
    public function urlProperties(string $class): array
    {
        if (isset($this->urls[$class])) {
            return $this->urls[$class];
        }

        $out = [];
        foreach ((new \ReflectionClass($class))->getProperties() as $p) {
            $attribute = $p->getAttributes(Url::class)[0] ?? null;
            if (null === $attribute) {
                continue;
            }

            $url = $attribute->newInstance();
            $key = $url->as ?? $p->getName();
            $short = ComponentName::short($class);

            if ($p->isStatic() || [] === $p->getAttributes(State::class)) {
                throw new \LogicException(\sprintf('The #[Url] property "%s" of <%s> must be a #[State] property.', $p->getName(), $short));
            }

            // PHP changes "." and " " in a query key to "_", and "[" starts a list.
            if (1 !== preg_match('/\A[A-Za-z0-9_-]+\z/', $key)) {
                throw new \LogicException(\sprintf('The query key "%s" of the #[Url] property "%s" of <%s> can have only letters, digits, "_" and "-".', $key, $p->getName(), $short));
            }

            if (!self::fitsQuery($p->getType())) {
                throw new \LogicException(\sprintf('The #[Url] property "%s" of <%s> must be a string, an int, a float, a bool, a backed enum, or an array of them.', $p->getName(), $short));
            }

            if (Url::DEFAULT !== $url->except && !(UrlQuery::isMap($url->except) ? self::acceptsArray($p->getType()) : null !== UrlQuery::convert($p->getType(), UrlQuery::encode($url->except, $key)))) {
                throw new \LogicException(\sprintf('The "except" value of the #[Url] property "%s" of <%s> does not fit the type of the property.', $p->getName(), $short));
            }

            if (isset($out[$key])) {
                throw new \LogicException(\sprintf('The #[Url] properties "%s" and "%s" of <%s> have the same query key "%s".', $out[$key][0]->getName(), $p->getName(), $short, $key));
            }

            $out[$key] = [$p, $url];
        }

        return $this->urls[$class] = $out;
    }

    /**
     * The #[Path] public properties of a class page, or the parameters of a function page: they
     * get the route values with their names.
     *
     * @return array<string, ?\ReflectionType> name => type
     */
    public function pathProps(string $page): array
    {
        if (isset($this->paths[$page])) {
            return $this->paths[$page];
        }

        $out = [];
        if (class_exists($page)) {
            foreach ($this->props($page) as $name => $p) {
                if ([] !== $p->getAttributes(Path::class)) {
                    $out[$name] = $p->getType();
                }
            }
        } elseif (\function_exists($page)) {
            foreach ((new \ReflectionFunction($page))->getParameters() as $p) {
                if (!$p->isVariadic()) {
                    $out[$p->getName()] = $p->getType();
                }
            }
        }

        return $this->paths[$page] = $out;
    }

    /**
     * The #[Header] properties of a class page: they get the values of the request headers.
     *
     * @return array<string, string> property name => header name
     *
     * @throws \LogicException when a #[Header] property is wrong (see checkHeader())
     */
    public function headerProps(string $page): array
    {
        if (isset($this->headers[$page])) {
            return $this->headers[$page];
        }

        if (!class_exists($page)) {
            return $this->headers[$page] = [];
        }

        $out = [];
        foreach ($this->props($page) as $name => $p) {
            $attribute = $p->getAttributes(Header::class)[0] ?? null;
            if (null !== $attribute) {
                $out[$name] = $attribute->newInstance()->name;
            }
        }

        return $this->headers[$page] = $out;
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @throws \LogicException when the #[Header] property is not on a page, is also a #[Path], has a type that is not bool, string or ?string, or has no default value
     */
    private static function checkHeader(\ReflectionClass $class, \ReflectionProperty $p): void
    {
        $what = \sprintf('The #[Header] property "%s" of <%s>', $p->getName(), ComponentName::short($class->getName()));

        if ([] === $class->getAttributes(Page::class)) {
            throw new \LogicException($what.' must be on a #[Page]: a component gets the value as a prop.');
        }

        if ([] !== $p->getAttributes(Path::class)) {
            throw new \LogicException($what.' cannot also be a #[Path]: it gets either a route value or a header.');
        }

        $type = $p->getType();
        if (!$type instanceof \ReflectionNamedType || !\in_array($type->getName(), ['bool', 'string'], true) || ('bool' === $type->getName() && $type->allowsNull())) {
            throw new \LogicException($what.' must be a bool, a string or a ?string.');
        }

        if (!$p->hasDefaultValue()) {
            throw new \LogicException(\sprintf('%s needs a default value for a request with no "%s" header.', $what, $p->getAttributes(Header::class)[0]->newInstance()->name));
        }
    }

    /**
     * The default values of the #[Path] properties of a class page, or of the parameters of a
     * function page: they make the route values optional (see Phem\Routing\PageLoader).
     *
     * @return array<string, mixed> name => default value
     */
    public function pathDefaults(string $page): array
    {
        $out = [];
        if (class_exists($page)) {
            foreach ($this->props($page) as $name => $p) {
                // As in PHP, an untyped property has the default null, also without `= null`.
                if ([] !== $p->getAttributes(Path::class) && $p->hasDefaultValue()) {
                    $out[$name] = $p->getDefaultValue();
                }
            }
        } elseif (\function_exists($page)) {
            foreach ((new \ReflectionFunction($page))->getParameters() as $p) {
                if ($p->isDefaultValueAvailable()) {
                    $out[$p->getName()] = $p->getDefaultValue();
                }
            }
        }

        return $out;
    }

    /**
     * The entities of the `on` argument of #[Broadcast] or #[Cache], with their fields.
     *
     * @param class-string<Broadcast|Cache>                    $attribute
     * @param array<string, array<class-string, list<string>>> $cache
     *
     * @return array<class-string, list<string>>
     *
     * @throws \LogicException when a class of `on` does not exist
     */
    private function entitiesOf(string $name, string $attribute, array &$cache): array
    {
        if (isset($cache[$name])) {
            return $cache[$name];
        }

        $instance = (self::reflect($name)?->getAttributes($attribute)[0] ?? null)?->newInstance();
        $short = substr($attribute, strrpos($attribute, '\\') + 1);

        $entities = [];
        foreach ($instance?->entities() ?? [] as $class => $fields) {
            if (!class_exists($class) && !interface_exists($class)) {
                throw new \LogicException(\sprintf('"%s" has #[%s(on: ...)] with the class "%s", which does not exist.', $name, $short, $class));
            }

            $entities[$class] = $fields;
        }

        return $cache[$name] = $entities;
    }

    /**
     * Whether a query string can hold a value of this type: no type, a scalar, a backed enum, an
     * array, or a union of them.
     */
    private static function fitsQuery(?\ReflectionType $type): bool
    {
        return match (true) {
            null === $type => true,
            $type instanceof \ReflectionNamedType => \in_array($type->getName(), ['string', 'int', 'float', 'bool', 'true', 'false', 'null', 'array', 'mixed'], true) || is_subclass_of($type->getName(), \BackedEnum::class),
            $type instanceof \ReflectionUnionType => array_all($type->getTypes(), self::fitsQuery(...)),
            default => false,
        };
    }

    /**
     * Whether a property of this type can get an array: no type, `array`, `iterable`, `mixed`, or
     * a union with one.
     */
    private static function acceptsArray(?\ReflectionType $type): bool
    {
        return match (true) {
            null === $type => true,
            $type instanceof \ReflectionNamedType => \in_array($type->getName(), ['array', 'iterable', 'mixed'], true),
            $type instanceof \ReflectionUnionType => array_any($type->getTypes(), self::acceptsArray(...)),
            default => false,
        };
    }

    /**
     * The reflection of a class or a function by its name, or null for another name (a template).
     *
     * @return \ReflectionClass<object>|\ReflectionFunction|null
     */
    private static function reflect(string $name): \ReflectionClass|\ReflectionFunction|null
    {
        return match (true) {
            class_exists($name) => new \ReflectionClass($name),
            \function_exists($name) => new \ReflectionFunction($name),
            default => null,
        };
    }
}
