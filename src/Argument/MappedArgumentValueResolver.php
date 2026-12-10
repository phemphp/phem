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

use Phem\Event;
use Phem\Form\ArgumentMapper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Gives the value that the middleware mapped and validated to a mapped parameter of a handler
 * (#[MapForm], #[MapUploadedFile]).
 */
final class MappedArgumentValueResolver implements ValueResolverInterface
{
    /**
     * @var list<ArgumentMapper>
     */
    private readonly array $mappers;

    /**
     * @param iterable<ArgumentMapper> $mappers the same mappers as Phem\Handler\MappedArgumentsMiddleware:
     *                                          they keep the value that it mapped for the event
     */
    public function __construct(iterable $mappers)
    {
        $this->mappers = array_values([...$mappers]);
    }

    /**
     * @return iterable<mixed>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $mapper = array_find($this->mappers, static fn (ArgumentMapper $mapper): bool => [] !== $argument->getAttributesOfType($mapper->attribute()));
        if (null === $mapper) {
            return [];
        }

        $event = $request->attributes->get(CallableArguments::EVENT);
        if (!$event instanceof Event) {
            throw new \LogicException(\sprintf('The #[%s] parameter $%s maps the input of an event: use it in an event handler.', new \ReflectionClass($mapper->attribute())->getShortName(), $argument->getName()));
        }

        return [$mapper->map($event, $argument)];
    }
}
