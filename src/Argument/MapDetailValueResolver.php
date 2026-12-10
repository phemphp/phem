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

use Phem\Attribute\MapDetail;
use Phem\Detail\DetailMapper;
use Phem\Event;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Gives the object of the detail of the event to a #[MapDetail] parameter of a handler (see
 * Phem\Attribute\MapDetail).
 */
final class MapDetailValueResolver implements ValueResolverInterface
{
    public function __construct(private readonly DetailMapper $details = new DetailMapper())
    {
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributesOfType(MapDetail::class)[0] ?? null;
        if (null === $attribute) {
            return [];
        }

        $event = $request->attributes->get(CallableArguments::EVENT);
        if (!$event instanceof Event) {
            throw new \LogicException(\sprintf('The #[MapDetail] parameter $%s maps the detail of an event: use it in an onCall handler.', $argument->getName()));
        }

        return [$this->details->map($event, $argument->getName(), (string) $argument->getType(), $attribute)];
    }
}
