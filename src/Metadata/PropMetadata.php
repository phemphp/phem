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

use Phem\Attribute\Component;
use Phem\Attribute\Header;
use Phem\Attribute\Page;
use Phem\Attribute\Path;
use Phem\Attribute\Prop;
use Phem\Attribute\State;
use Phem\Binding\ComponentName;
use Phem\Binding\PropError;

/**
 * The props of the components: the parameters of a function component, and the #[Prop] properties of a
 * class component.
 */
final class PropMetadata
{
    /**
     * @var array<string, array<string, Parameter>>
     */
    private array $parameters = [];

    /**
     * @var array<string, array<string, \ReflectionProperty>>
     */
    private array $props = [];

    /**
     * @var array<string, ?\ReflectionProperty>
     */
    private array $rests = [];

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

            if (!PropType::acceptsArray($p->getType())) {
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
}
