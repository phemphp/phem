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
use Phem\Event;
use Phem\Reply;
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

    public function __construct(private readonly HandlerAttributes $attributes = new HandlerAttributes())
    {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        foreach ($this->attributes->arguments($handler) as $argument) {
            foreach (self::ATTRIBUTES as $symfony => $phem) {
                if ([] !== $argument->getAttributesOfType($symfony)) {
                    throw new \LogicException(\sprintf('The parameter $%s of "%s" has the Symfony attribute #[%s]: a handler gets no request payload. Use %s.', $argument->getName(), self::nameOf($handler), new \ReflectionClass($symfony)->getShortName(), $phem));
                }
            }
        }

        return $next();
    }

    private static function nameOf(\Closure $handler): string
    {
        $function = new \ReflectionFunction($handler);
        $class = $function->getClosureScopeClass();

        return null !== $class && $class->hasMethod($function->getName()) ? $class->name.'::'.$function->getName().'()' : $function->getName().'()';
    }
}
