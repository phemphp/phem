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
use Phem\State\StateValidator;

/**
 * Validates the component of a #[Validated] handler (a method, or a closure of `render()`), and
 * stops the event when the component has errors (see Phem\Attribute\Validated).
 */
final class ValidationMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly StateValidator $validator = new StateValidator(),
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        $validated = $call->attributes(Validated::class)[0] ?? null;
        if (null === $validated) {
            // An #[Async] handler does not change the state: the errors stay as they are.
            $submitted = 'submit' === $call->event->type && [] === $call->attributes(Async::class);
            $component = $submitted ? $call->component : null;
            if (null !== $component) {
                $this->validator->submitted($component);
            }

            return $next();
        }

        $component = $call->component;
        if (null === $component) {
            throw new \LogicException('A #[Validated] handler must be a method or a closure of a class component: a static function has no component to validate.');
        }

        if (!$this->validator->submit($component, $validated->groups)) {
            return null;
        }

        return $next();
    }
}
