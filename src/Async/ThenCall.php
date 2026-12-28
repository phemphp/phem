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

namespace Phem\Async;

/**
 * A call that a handler asked for with `$reply->then()`: a method of a component of the page, with
 * its arguments. It goes to the browser, signed, and comes back as the next event (see
 * Phem\Controller\EventController).
 *
 * @internal
 */
final class ThenCall
{
    /**
     * @param string      $handler   the id of the call, as of a handler in the markup: "<fiber>.<fingerprint of the method>"
     * @param list<mixed> $arguments the values of the arguments in JSON (see Phem\State\StateType)
     * @param int|null    $timeout   the timeout of an #[Async] method, or null for a normal method
     * @param string      $method    the name of the method for a message: the browser does not get it
     */
    public function __construct(
        public readonly string $handler,
        public readonly array $arguments,
        public readonly ?int $timeout = null,
        public readonly string $method = '',
    ) {
    }

    /**
     * @return array{handler: string, arguments: list<mixed>}
     */
    public function toArray(): array
    {
        return ['handler' => $this->handler, 'arguments' => $this->arguments];
    }

    /**
     * The call of a value of toArray(). The value is signed, so only its form can be of an earlier
     * version of Phem.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data) || !\is_string($data['handler'] ?? null) || !\is_array($data['arguments'] ?? null)) {
            return null;
        }

        return new self($data['handler'], array_values($data['arguments']));
    }
}
