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

use Phem\Attribute\Async;
use Phem\Attribute\Validated;
use Phem\Event;
use Phem\Reply;
use Phem\State\StateValidator;

/**
 * Validates the component of a #[Validated] handler (a method, or a closure of `render()`), and
 * stops the event when the component has errors (see Phem\Attribute\Validated).
 */
final class ValidationMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly StateValidator $validator = new StateValidator(),
        private readonly HandlerAttributes $attributes = new HandlerAttributes(),
    ) {
    }

    public function handle(\Closure $handler, Event $event, Reply $reply, \Closure $next): mixed
    {
        $validated = $this->attributes->of($handler, Validated::class)[0] ?? null;
        if (null === $validated) {
            // An #[Async] handler does not change the state: the errors stay as they are.
            $submitted = 'submit' === $event->type && [] === $this->attributes->of($handler, Async::class);
            $component = $submitted ? new \ReflectionFunction($handler)->getClosureThis() : null;
            if (null !== $component) {
                $this->validator->submitted($component);
            }

            return $next();
        }

        $component = new \ReflectionFunction($handler)->getClosureThis();
        if (null === $component) {
            throw new \LogicException('A #[Validated] handler must be a method or a closure of a class component: a static function has no component to validate.');
        }

        if (!$this->validator->submit($component, $validated->groups)) {
            return null;
        }

        return $next();
    }
}
