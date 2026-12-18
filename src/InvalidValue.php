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

namespace Phem;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The value of an event is not of the type that the handler asks for (see Phem\EventValue). The
 * browser of a user does not send such a value, so the event gets a 400. The message has the
 * type of the value and not the value, which can be long or private.
 */
final class InvalidValue extends BadRequestHttpException
{
    /**
     * @param string $expected the type that the handler asks for, with its article (`an integer`)
     */
    public function __construct(public readonly string $expected, public readonly mixed $value)
    {
        parent::__construct(\sprintf('The value of the event is not valid: it must be %s, %s given.', $expected, get_debug_type($value)));
    }
}
