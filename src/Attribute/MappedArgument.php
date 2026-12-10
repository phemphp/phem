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

/**
 * An attribute of a handler parameter whose value comes from the input of the event (#[MapForm],
 * #[MapUploadedFile]): a Phem\Form\ArgumentMapper maps it, and a call in the markup can't give it
 * an argument.
 */
interface MappedArgument
{
}
