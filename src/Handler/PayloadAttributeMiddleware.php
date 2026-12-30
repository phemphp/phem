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

use Phem\Attribute\MapForm;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;

/**
 * Stops a handler with a Symfony payload attribute on a parameter (#[MapRequestPayload],
 * #[MapQueryString], #[MapUploadedFile]), and names the Phem attribute to use. Symfony reads the
 * payload in a kernel listener, which a handler call does not dispatch.
 */
final class PayloadAttributeMiddleware implements HandlerMiddleware
{
    /**
     * The Symfony attributes and their Phem attribute.
     */
    private const ATTRIBUTES = [
        MapUploadedFile::class => \Phem\Attribute\MapUploadedFile::class,
        MapRequestPayload::class => MapForm::class,
        MapQueryString::class => MapForm::class,
    ];

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        foreach ($call->parameters() as $argument) {
            foreach (self::ATTRIBUTES as $symfony => $phem) {
                if ([] !== $argument->getAttributesOfType($symfony)) {
                    throw new \LogicException(\sprintf('The parameter $%s of "%s" has the Symfony attribute #[%s]: a handler gets no request payload. Use %s.', $argument->getName(), self::nameOf($call), new \ReflectionClass($symfony)->getShortName(), $phem));
                }
            }
        }

        return $next();
    }

    private static function nameOf(HandlerCall $call): string
    {
        $method = $call->method();

        return (null !== $method ? $method->class.'::'.$method->name : $call->function->getName()).'()';
    }
}
