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

namespace Phem\Argument;

use Phem\Detail\DetailMapper;
use Phem\Event;
use Phem\Form\FormMapper;
use Phem\Form\UploadedFileMapper;
use Phem\Reply;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;

/**
 * The arguments of a function page, of an event handler or of the mount() of a class component,
 * as for a Symfony controller.
 */
final class CallableArguments
{
    /**
     * The request attribute of the event of a handler.
     */
    public const EVENT = '_phem_event';

    /**
     * The request attribute of the reply of a handler call.
     */
    public const REPLY = '_phem_reply';

    /**
     * The request attribute of the route values of a function page, by parameter name.
     */
    public const PATH = '_phem_path';

    /**
     * The request attribute of the function page whose services the parameters get.
     */
    public const SERVICES = '_phem_services';

    /**
     * The request attribute of the arguments of a handler call, by parameter name.
     */
    public const CALL = '_phem_call';

    private readonly ArgumentResolverInterface $resolver;

    /**
     * @param ArgumentResolverInterface|null $resolver the `argument_resolver` service, or the Phem
     *                                                 resolvers and the default Symfony resolvers
     */
    public function __construct(?ArgumentResolverInterface $resolver = null)
    {
        $this->resolver = $resolver ?? new ArgumentResolver(null, [new CallValueResolver(), new MappedArgumentValueResolver([new FormMapper(), new UploadedFileMapper(), new DetailMapper()]), new PathValueResolver(), new RequestAttributeValueResolver(Event::class, self::EVENT), new RequestAttributeValueResolver(Reply::class, self::REPLY), new HeardEventValueResolver(), ...ArgumentResolver::getDefaultArgumentValueResolvers()]);
    }

    /**
     * @param \Closure|callable-string $callable a handler, the mount() of a class component, or the name of a function page
     * @param Request|null             $request  the request of the page or of the event, or null outside a request
     * @param array<string, mixed>     $path     the converted route values of a function page
     * @param list<mixed>              $bound    the arguments of a handler call in the markup
     *
     * @return list<mixed>
     *
     * @throws \ArgumentCountError when the call has more arguments than the handler has parameters
     */
    public function of(\Closure|string $callable, ?Request $request = null, ?Event $event = null, ?Reply $reply = null, array $path = [], array $bound = []): array
    {
        $function = new \ReflectionFunction($callable);
        $call = self::call($function, $bound);
        if (0 === $function->getNumberOfParameters()) {
            return [];
        }

        // The Symfony ServiceValueResolver finds the services of a method by `_controller`: the
        // class of the object, not the class that declares the method (an inherited method).
        $object = $function->getClosureThis();
        $class = null !== $object ? new \ReflectionObject($object) : $function->getClosureScopeClass();
        $method = null !== $class && $class->hasMethod($function->getName()) ? $class->name.'::'.$function->getName() : null;

        $attributes = [
            '_controller' => $method,
            self::EVENT => $event,
            self::REPLY => $reply,
            self::PATH => $path,
            self::SERVICES => \is_string($callable) ? ltrim($callable, '\\') : null,
            self::CALL => $call,
        ];

        $request = ($request ?? Request::create('/'))->duplicate(attributes: $attributes + ($request?->attributes->all() ?? []));

        return array_values($this->resolver->getArguments($request, $callable, $function));
    }

    /**
     * The arguments of a call by parameter name: the first parameters get them in order, and a
     * variadic parameter gets the rest as a list.
     *
     * @param list<mixed> $bound
     *
     * @return array<string, mixed>
     *
     * @throws \ArgumentCountError when the call has more arguments than the handler has parameters
     */
    public static function call(\ReflectionFunction $function, array $bound): array
    {
        $call = [];
        foreach ($function->getParameters() as $i => $parameter) {
            if (!\array_key_exists($i, $bound)) {
                break;
            }

            if ($parameter->isVariadic()) {
                $call[$parameter->getName()] = \array_slice($bound, $i);

                return $call;
            }

            $call[$parameter->getName()] = $bound[$i];
        }

        if (\count($call) < \count($bound)) {
            throw new \ArgumentCountError(\sprintf('The handler "%s" has %d parameters, but its call in the markup has %d arguments.', self::nameOf($function), $function->getNumberOfParameters(), \count($bound)));
        }

        return $call;
    }

    private static function nameOf(\ReflectionFunction $function): string
    {
        $class = $function->getClosureScopeClass();

        return null !== $class && $class->hasMethod($function->getName()) ? $class->name.'::'.$function->getName().'()' : $function->getName().'()';
    }
}
