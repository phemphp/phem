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

namespace Phem\Http;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * What an event sends of a load of `<Suspense>` boundaries that ended after other events changed
 * the page, to join its content with the page of now (see Phem\State\JoinedState).
 */
final class EndedLoad
{
    /**
     * @param string|null  $state     the signed JSON of the page state after the load, or null when the event sends only the signature
     * @param string       $signature the signature of that state
     * @param list<string> $heard     the fingerprints of the events that the handlers of the page dispatched during the load (see Phem\Listener\HeardEvent)
     */
    public function __construct(
        public readonly ?string $state,
        public readonly string $signature,
        public readonly array $heard = [],
    ) {
    }

    /**
     * @throws BadRequestHttpException when the value does not come from the browser
     */
    public static function fromPayload(mixed $load): ?self
    {
        if (null === $load) {
            return null;
        }

        if (!\is_array($load) || !\is_string($load['signature'] ?? null) || !\is_string($load['state'] ?? '')) {
            throw new BadRequestHttpException('A load that ended has its signature, and its state or none.');
        }

        return new self($load['state'] ?? null, $load['signature'], array_values(array_filter((array) ($load['heard'] ?? []), \is_string(...))));
    }
}
