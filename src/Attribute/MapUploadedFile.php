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

namespace Phem\Attribute;

use Symfony\Component\Validator\Constraint;

/**
 * Gives the uploaded files of an event to a parameter of the handler, and validates each file:
 * `public function upload(#[MapUploadedFile(new Assert\File(maxSize: '5M'))] array $files): void`.
 * An `array` parameter gets the list of the files, an UploadedFile parameter (or a parent class
 * of it) gets one file. Another type, or a variadic parameter, is an error. When a file is not valid, the handler does not run, and the errors go to the
 * Validation of the component, with the errors of #[MapForm] (see Phem\Attribute\MapForm).
 *
 * The Symfony #[MapUploadedFile] works only in a controller: a handler gets no request payload.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapUploadedFile implements MappedArgument
{
    /**
     * @param Constraint|list<Constraint>|null $constraints the constraints of each file. No
     *                                                      constraint validates nothing
     * @param string|null                      $name        the name of the file input: `avatar`,
     *                                                      `photos` for `photos[]`, or
     *                                                      `doc[file]`. Null is the name of the
     *                                                      parameter. A `drop` or a `paste` gives
     *                                                      all the files of the event
     */
    public function __construct(
        public readonly Constraint|array|null $constraints = null,
        public readonly ?string $name = null,
    ) {
    }
}
