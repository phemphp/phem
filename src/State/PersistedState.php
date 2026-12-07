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

namespace Phem\State;

use Phem\Metadata\ComponentMetadata;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Signs and verifies the state of a persistent component (`#[Component(persistent: true)]`), and
 * reads the states that the browser sends back in the `X-Phem-Persist` header of a visit.
 *
 * The value is "<json>|<shape>.<signature>", with the signature of StateCodec. The shape is a
 * hash of the names and the types of the #[State] properties of the class: a value from before a
 * deploy that changes them is not valid, and the layout starts fresh. The "page" of the signature
 * is "persist:<identity>:<shape>": a value is valid only for its component and its key, and a
 * page state is never a persisted state (a class name has no ":").
 *
 * The identities of the header come from the browser: the server verifies the signature before
 * it reads the class of an identity, so a made-up identity loads no class and fills no cache.
 *
 * A signature does not make a state trusted: the browser keeps the state, and it can send back
 * an older value that the server signed for the same component. Keep limits and security
 * decisions in the database or the session, not in #[State].
 */
final class PersistedState
{
    public const HEADER = 'X-Phem-Persist';
    /**
     * The most bytes of the header. The client sends no header above it.
     */
    public const MAX_HEADER = 4096;

    public function __construct(
        private readonly StateCodec $codec,
        private readonly ?RequestStack $requests = null,
        private readonly ComponentMetadata $metadata = new ComponentMetadata(),
    ) {
    }

    /**
     * The identity of a persistent fiber: its class, or "<class>@<key>" for a fiber with a key.
     */
    public static function identity(string $fqcn, ?string $key): string
    {
        return null !== $key ? $fqcn.'@'.$key : $fqcn;
    }

    /**
     * The value of the `data-phem-persist-state` attribute, signed for the main request (its
     * session, see StateCodec).
     *
     * @param array<string, mixed> $state
     */
    public function encode(string $identity, array $state): string
    {
        $shape = $this->shape($identity);
        [$json, $signature] = $this->codec->encode($state, self::page($identity, $shape), $this->requests?->getMainRequest());

        return $json.'|'.$shape.'.'.$signature;
    }

    /**
     * @return array<string, mixed>|null null for a value that is not valid or too old, or that is
     *                                   for another identity or another session
     */
    public function decode(string $identity, string $value, ?Request $request): ?array
    {
        $parts = self::split($value);
        if (null === $parts) {
            return null;
        }

        [$json, $shape, $signature] = $parts;

        try {
            $state = $this->codec->decode($json, $signature, self::page($identity, $shape), $request);
        } catch (\JsonException) {
            return null;
        }

        // After the signature: the identity is a component that the server signed.
        return null !== $state && $shape === $this->shape($identity) ? $state : null;
    }

    /**
     * The valid states of the header of a request: identity => state. The first valid entry of
     * an identity wins. A header above MAX_HEADER gives no state.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fromRequest(Request $request): array
    {
        $states = [];
        foreach ($this->entries($request) as [$identity, $value]) {
            if (isset($states[$identity])) {
                continue;
            }

            $state = $this->decode($identity, $value, $request);
            if (null !== $state) {
                $states[$identity] = $state;
            }
        }

        return $states;
    }

    /**
     * The valid values of the header of an event request, signed again with the time of now:
     * identity => value. The JSON text stays the same: the browser puts a value only on the
     * element that still has this JSON. The answer of the event gives them to the browser, so a
     * value gets no older than the state of the page while the user stays on it.
     *
     * @return array<string, string>
     */
    public function renewed(Request $request): array
    {
        $values = [];
        foreach ($this->entries($request) as [$identity, $value]) {
            $parts = self::split($value);
            if (isset($values[$identity]) || null === $parts) {
                continue;
            }

            [$json, $shape, $signature] = $parts;

            try {
                $renewed = $this->codec->renew($json, $signature, self::page($identity, $shape), $request);
            } catch (\JsonException) {
                continue;
            }

            // After the signature, as in decode().
            if (null !== $renewed && $shape === $this->shape($identity)) {
                $values[$identity] = $json.'|'.$shape.'.'.$renewed;
            }
        }

        return $values;
    }

    /**
     * The entries of the header, in their order: [identity, value]. A header above MAX_HEADER
     * gives no entry.
     *
     * @return iterable<array{0: string, 1: string}>
     */
    private function entries(Request $request): iterable
    {
        $header = (string) $request->headers->get(self::HEADER, '');
        if ('' === $header || \strlen($header) > self::MAX_HEADER) {
            return;
        }

        foreach (explode(',', $header) as $entry) {
            $parts = explode('=', trim($entry), 2);
            if (2 !== \count($parts)) {
                continue;
            }

            $identity = rawurldecode($parts[0]);
            if ('' !== $identity) {
                yield [$identity, rawurldecode($parts[1])];
            }
        }
    }

    /**
     * The JSON, the shape and the signature of StateCodec of a value, or null.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private static function split(string $value): ?array
    {
        $at = strrpos($value, '|');
        if (false === $at) {
            return null;
        }

        $signature = substr($value, $at + 1);
        $dot = strpos($signature, '.');
        if (false === $dot) {
            return null;
        }

        return [substr($value, 0, $at), substr($signature, 0, $dot), substr($signature, $dot + 1)];
    }

    private static function page(string $identity, string $shape): string
    {
        return 'persist:'.$identity.':'.$shape;
    }

    /**
     * A hash of the names and the types of the #[State] properties of the class of an identity,
     * or '' for a class that does not exist (a function component).
     */
    private function shape(string $identity): string
    {
        $fqcn = explode('@', $identity, 2)[0];
        if (!class_exists($fqcn)) {
            return '';
        }

        $properties = array_map(static fn (\ReflectionProperty $p): string => $p->getName().':'.$p->getType(), $this->metadata->stateProperties($fqcn));

        return hash('xxh128', implode("\n", $properties));
    }
}
