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

use Phem\Toast;
use Phem\ToastType;

/**
 * The flash types of the flash bag that are toasts, and the conversion between a toast and a
 * flash (see FlashedEvents).
 *
 * The four ToastType values (`info`, `success`, `warning`, `error`) are always toast types, and
 * the `phem.toast.flashes` option adds others (`notice: info`). The value of a toast flash is a
 * Phem\Toast (its string is the message, for `app.flashes` in Twig), a string, or an array with
 * the keys of Toast::detail().
 *
 * @internal
 */
final class FlashTypes
{
    /**
     * @var array<string, ToastType>
     */
    private readonly array $types;

    /**
     * @param array<string, string> $aliases more flash types of toasts: the flash type, and the
     *                                       ToastType value of its toasts
     *
     * @throws \InvalidArgumentException for a value that is not a ToastType value
     */
    public function __construct(array $aliases = [])
    {
        $types = [];
        foreach (ToastType::cases() as $type) {
            $types[$type->value] = $type;
        }

        foreach ($aliases as $flash => $toast) {
            $types[$flash] = ToastType::tryFrom($toast) ?? throw new \InvalidArgumentException(\sprintf('The flash type "%s" shows toasts of the type "%s", but a toast type is one of "%s".', $flash, $toast, implode('", "', array_column(ToastType::cases(), 'value'))));
        }

        $this->types = $types;
    }

    /**
     * Whether the flashes of this type are toasts.
     */
    public function owns(string $type): bool
    {
        return isset($this->types[$type]);
    }

    /**
     * The flash of the detail of a `toast` event: its type and its value, or null for a toast
     * with no message (the browser would show nothing). A toast with no type goes in the `info`
     * type: its Phem\Toast keeps no type.
     *
     * @return array{string, Toast}|null
     */
    public function flash(mixed $detail): ?array
    {
        $toast = Toast::fromDetail($detail);

        return null === $toast ? null : [($toast->type ?? ToastType::Info)->value, $toast];
    }

    /**
     * The `toast` event of a flash, or null for a value that is not a toast.
     *
     * @return array{name: string, detail: mixed}|null
     */
    public function event(string $type, mixed $value): ?array
    {
        $default = $this->types[$type] ?? null;
        if (null === $default) {
            return null;
        }

        // The value of an addFlash() of the application: a message, or the detail of a toast.
        $toast = match (true) {
            $value instanceof Toast => $value,
            \is_string($value), $value instanceof \Stringable => Toast::fromDetail(['message' => (string) $value, 'type' => $default->value]),
            \is_array($value) => Toast::fromDetail($value + ['type' => $default->value]),
            default => null,
        };

        return null === $toast ? null : ['name' => 'toast', 'detail' => $toast->detail()];
    }
}
