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

use Phem\Attribute\MappedArgument;
use Phem\Event;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Maps the input of an event to the parameters of a handler with its attribute (#[MapForm],
 * #[MapUploadedFile]), and validates the value.
 */
interface ArgumentMapper
{
    /**
     * @return class-string<MappedArgument> the attribute of the parameters that it maps
     */
    public function attribute(): string;

    /**
     * Maps and validates the value of a parameter, one time for each event.
     *
     * @throws InvalidInput when the value is not valid
     */
    public function map(Event $event, ArgumentMetadata $argument): mixed;
}
