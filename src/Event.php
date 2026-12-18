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

namespace Phem;

use Phem\Http\FormFields;

/**
 * The event that a handler receives (`onClick={{ handleClick }}` → `handleClick(Event $e)`).
 * The handler declares it at any position, or not at all. The event has only the input of the
 * event: a handler that replies declares `Reply $reply` (see Phem\Reply).
 */
final class Event
{
    /**
     * The name of the multipart parts of the files of a `drop` or a `paste` (`_phem_files[]`).
     */
    public const FILES = '_phem_files';

    /**
     * The events whose files are a list in `$files` (see FILES).
     */
    private const DATA_TRANSFERS = ['drop', 'paste'];

    /**
     * @param mixed                   $value  the `value` of the element: a string, a number
     *                                        (`<progress>`, `<li>`), or null. A `<select
     *                                        multiple>` gives its first selected option only.
     *                                        The browser makes it: value() gives it in a checked
     *                                        type
     * @param array<string, mixed>    $form   the fields of the form of the element: name => value,
     *                                        or the list of values of a name
     * @param array<array-key, mixed> $files  the files of the form, for `submit`: name => an
     *                                        UploadedFile. For `drop` and `paste`: the list of
     *                                        the dropped or pasted files
     * @param string|null             $text   the text of a `drop` or a `paste` (`text/plain`), or
     *                                        an empty string
     * @param mixed                   $detail the detail of a `call` (`onCall`). The browser makes
     *                                        it, so the handler must check it, as `$value`, or map
     *                                        it with #[MapDetail]
     */
    public function __construct(
        public readonly string $type,
        public readonly mixed $value = null,
        public readonly ?bool $checked = null,
        public readonly ?string $key = null,
        public readonly array $form = [],
        public readonly array $files = [],
        public readonly ?string $text = null,
        public readonly mixed $detail = null,
    ) {
    }

    /**
     * The value in the type that the handler expects: `$e->value()->toInt()`,
     * `$e->value()->toString()->trim()` (see EventValue). `$value` is the value as the browser
     * sent it.
     */
    public function value(): EventValue
    {
        return new EventValue($this->value);
    }

    /**
     * Whether the files of the event are a list: the dropped or pasted files have no form field.
     */
    public function isDataTransfer(): bool
    {
        return \in_array($this->type, self::DATA_TRANSFERS, true);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $files the files of a multipart event (`$request->files->all()`)
     */
    public static function fromArray(array $data, array $files = []): self
    {
        // Append to the list of each name: a copy of the list for each value takes quadratic time.
        $values = [];
        foreach (FormFields::of($data['form'] ?? null) as [$name, $value]) {
            $values[$name][] = $value;
        }

        $form = array_map(static fn (array $list): string|array => 1 === \count($list) ? $list[0] : $list, $values);
        $type = (string) ($data['type'] ?? '');

        // The files of a drop or a paste have no form field: they are a list.
        if (\in_array($type, self::DATA_TRANSFERS, true)) {
            $files = \is_array($files[self::FILES] ?? null) ? array_values($files[self::FILES]) : [];
        }

        return new self(
            $type,
            $data['value'] ?? null,
            isset($data['checked']) ? (bool) $data['checked'] : null,
            isset($data['key']) ? (string) $data['key'] : null,
            $form,
            $files,
            isset($data['text']) ? (string) $data['text'] : null,
            $data['detail'] ?? null,
        );
    }
}
