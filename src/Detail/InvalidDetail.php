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

namespace Phem\Detail;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The detail of a `phem:call` event does not give a valid object (see Phem\Attribute\MapDetail).
 * The handler does not run, and the event gets a 400. The message lists the errors, so the log
 * and the profiler show them.
 */
final class InvalidDetail extends BadRequestHttpException
{
    /**
     * @param non-empty-array<string, string> $errors   the first error of each field. The field
     *                                                  `''` is the detail itself
     * @param \Throwable|null                 $previous the error of the Serializer, for the log
     */
    public function __construct(public readonly array $errors, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('The detail of the call is not valid: %s', implode(' ', array_map(static fn (string $f, string $e): string => '' === $f ? $e : \sprintf('"%s": %s', $f, $e), array_keys($errors), $errors))), $previous);
    }
}
