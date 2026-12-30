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

/**
 * The input of an event does not give a valid object (see InputMapper). The mapper of the
 * parameter turns it into its own exception.
 *
 * @internal
 */
final class RejectedInput extends \RuntimeException
{
    /**
     * @param non-empty-array<string, string> $errors   the first error of each field, with the paths of
     *                                                  the object. The field `''` is the object itself
     * @param \Throwable|null                 $previous the error of the Serializer, for the log
     */
    public function __construct(public readonly array $errors, ?\Throwable $previous = null)
    {
        parent::__construct('The input of the event is not valid.', previous: $previous);
    }
}
