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

use Phem\Attribute\Async;
use Phem\Event;
use Phem\Form\ArgumentMapper;
use Phem\Form\InvalidInput;
use Phem\Reply;
use Phem\State\StateValidator;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Maps the input of the event for each mapped parameter of a handler (#[MapForm],
 * #[MapUploadedFile]), before the handler and its transaction. When a value is not valid, the
 * handler does not run, and the errors of all the mapped parameters go to the component.
 */
final class MappedArgumentsMiddleware implements HandlerMiddleware
{
    /**
     * @var list<ArgumentMapper>
     */
    private readonly array $mappers;

    /**
     * @param iterable<ArgumentMapper> $mappers the same mappers as
     *                                          Phem\Argument\MappedArgumentValueResolver
     */
    public function __construct(
        iterable $mappers,
        private readonly StateValidator $validator = new StateValidator(),
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
        $this->mappers = array_values([...$mappers]);
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        $mapped = [];
        foreach ($this->attributes->arguments($handler) as $argument) {
            $mapper = $this->mapperOf($argument);
            if (null !== $mapper) {
                $mapped[] = [$mapper, $argument];
            }
        }

        if ([] === $mapped) {
            return $next();
        }

        // All the errors of one submit: the first error of each field.
        $errors = [];
        foreach ($mapped as [$mapper, $argument]) {
            try {
                $mapper->map($event, $argument);
            } catch (InvalidInput $e) {
                $errors += $e->errors;
            }
        }

        // An #[Async] handler does not change the state: its first error goes to a toast.
        $component = [] === $this->attributes->of($handler, Async::class) ? new \ReflectionFunction($handler)->getClosureThis() : null;
        if ([] === $errors) {
            $this->validator->mapped($component, []);

            return $next();
        }

        // The first error with a message: a constraint can have an empty message.
        $message = array_find($errors, static fn (string $error): bool => '' !== trim($error));

        if (!$this->validator->mapped($component, $errors) && null !== $message) {
            $reply->toast->error($message);
        }

        return null;
    }

    private function mapperOf(ArgumentMetadata $argument): ?ArgumentMapper
    {
        return array_find($this->mappers, static fn (ArgumentMapper $mapper): bool => [] !== $argument->getAttributesOfType($mapper->attribute()));
    }
}
