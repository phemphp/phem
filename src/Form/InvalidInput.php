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

namespace Phem\Form;

/**
 * The input of an event does not give a valid value to a mapped parameter (#[MapForm],
 * #[MapUploadedFile]). The handler does not run, and Phem\Handler\MappedArgumentsMiddleware shows
 * the errors.
 *
 * @internal
 */
final class InvalidInput extends \RuntimeException
{
    /**
     * @param non-empty-array<string, string> $errors   the first error of each field
     * @param \Throwable|null                 $previous the error of the Serializer, for the log
     */
    public function __construct(public readonly array $errors, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('The input of the event is not valid: %s', implode(' ', array_map(static fn (string $f, string $e): string => \sprintf('"%s": %s', $f, $e), array_keys($errors), $errors))), previous: $previous);
    }
}
