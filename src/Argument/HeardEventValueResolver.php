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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * The event of a listener (see Phem\Attribute\On): a parameter whose type the event has gets it,
 * as `reload(CartChanged $event)`.
 */
final class HeardEventValueResolver implements ValueResolverInterface
{
    /**
     * The request attribute of the event of a listener call.
     */
    public const ATTRIBUTE = '_phem_heard';

    /**
     * The request of a listener call: the request of the event, with the event that it heard.
     */
    public static function with(?Request $request, object $event): Request
    {
        $request ??= Request::create('/');

        return $request->duplicate(attributes: [self::ATTRIBUTE => $event] + $request->attributes->all());
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $event = $request->attributes->get(self::ATTRIBUTE);
        $type = $argument->getType();
        if (!\is_object($event) || null === $type || $argument->isVariadic() || !self::fits($event, $type)) {
            return [];
        }

        return [$event];
    }

    /**
     * Whether the event has the type of the parameter: one class of a union type
     * (`CartChanged|CartCleared $event`), or all the classes of an intersection type.
     */
    private static function fits(object $event, string $type): bool
    {
        foreach (explode('|', $type) as $union) {
            $all = true;
            foreach (explode('&', trim($union, '()')) as $class) {
                $all = $all && is_a($event, $class);
            }

            if ($all) {
                return true;
            }
        }

        return false;
    }
}
