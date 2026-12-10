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

namespace Phem\Handler;

use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadataFactory;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadataFactoryInterface;

/**
 * The attributes of an event handler, for the middleware: the attributes of its method or of
 * its closure, and of its parameters.
 */
final class HandlerAttributes
{
    /**
     * @var array<string, list<object>>
     */
    private array $methods = [];

    /**
     * @var array<string, list<ArgumentMetadata>>
     */
    private array $arguments = [];

    public function __construct(
        private readonly ArgumentMetadataFactoryInterface $metadata = new ArgumentMetadataFactory(),
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function of(\Closure $handler, string $class): array
    {
        $function = new \ReflectionFunction($handler);
        $key = self::keyOf($function, $class);
        if (null !== $key && isset($this->methods[$key])) {
            /**
             * @var list<T> $cached
             */
            $cached = $this->methods[$key];

            return $cached;
        }

        /**
         * @var list<T> $attributes
         */
        $attributes = array_map(static fn (\ReflectionAttribute $a): object => $a->newInstance(), $function->getAttributes($class));
        if (null !== $key) {
            $this->methods[$key] = $attributes;
        }

        return $attributes;
    }

    /**
     * The metadata of the parameters of a handler: their names, types and attributes.
     *
     * @return list<ArgumentMetadata>
     */
    public function arguments(\Closure $handler): array
    {
        $function = new \ReflectionFunction($handler);
        $key = self::keyOf($function, ArgumentMetadata::class);
        if (null !== $key && isset($this->arguments[$key])) {
            return $this->arguments[$key];
        }

        $arguments = array_values($this->metadata->createArgumentMetadata($handler, $function));
        if (null !== $key) {
            $this->arguments[$key] = $arguments;
        }

        return $arguments;
    }

    /**
     * A method has one name. Two closures on one line have the same name: no cache for them.
     */
    private static function keyOf(\ReflectionFunction $function, string $class): ?string
    {
        $scope = $function->getClosureScopeClass();

        return null !== $scope && $scope->hasMethod($function->getName()) ? $scope->name.'::'.$function->getName().'@'.$class : null;
    }
}
