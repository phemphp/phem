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

/**
 * The form fields of an event, in their order. The browser sends [name, value] pairs, so a name
 * can have more than one value (`<select multiple>`, checkboxes).
 */
final class FormFields
{
    /**
     * @return list<array{string, string}>
     */
    public static function of(mixed $form): array
    {
        if (!\is_array($form)) {
            return [];
        }

        $fields = [];
        foreach ($form as $name => $value) {
            if (\is_int($name) && \is_array($value) && \is_string($value[0] ?? null) && \is_scalar($value[1] ?? null)) {
                $fields[] = [$value[0], (string) $value[1]];
            } elseif (\is_string($name) && \is_scalar($value)) {
                $fields[] = [$name, (string) $value];
            }
        }

        return $fields;
    }

    /**
     * The fields in nested arrays, as PHP makes them from the body of a normal POST: FormData
     * gives flat names (`scientist[name]`, `tags[]`). The `max_input_vars` setting of PHP does not
     * limit them: an event has its own limit (see EventBody).
     *
     * @param list<array{string, string}> $fields
     *
     * @return array<array-key, mixed>
     */
    public static function nested(array $fields): array
    {
        $limit = max(1, (int) \ini_get('max_input_vars'));
        if (\count($fields) <= $limit) {
            return self::parse($fields);
        }

        // parse_str() drops the fields after the limit, with only a warning: it gets them in parts.
        $nested = [];
        foreach (array_chunk(self::numbered($fields), $limit) as $part) {
            $nested = array_replace_recursive($nested, self::parse($part));
        }

        return $nested;
    }

    /**
     * @param list<array{string, string}> $fields
     *
     * @return array<array-key, mixed>
     */
    private static function parse(array $fields): array
    {
        parse_str(implode('&', array_map(static fn (array $f): string => rawurlencode($f[0]).'='.rawurlencode($f[1]), $fields)), $nested);

        return $nested;
    }

    /**
     * The fields with a number in each empty key, as PHP numbers them (`tags[]` and `tags[]` are
     * `tags[0]` and `tags[1]`): a part of the fields goes on after the keys of the parts before it.
     *
     * @param list<array{string, string}> $fields
     *
     * @return list<array{string, string}>
     */
    private static function numbered(array $fields): array
    {
        /** @var array<string, int> $next the array => its next number */
        $next = [];
        foreach ($fields as &$field) {
            $array = explode('[', $field[0], 2)[0];

            $field[0] = (string) preg_replace_callback('/\[([^\]]*)\]/', static function (array $m) use (&$array, &$next): string {
                $key = '' !== trim($m[1]) ? $m[1] : (string) ($next[$array] ?? 0);
                if ((string) (int) $key === $key) {
                    $next[$array] = max($next[$array] ?? \PHP_INT_MIN, (int) $key + 1);
                }

                $array .= '['.$key.']';

                return '['.$key.']';
            }, $field[0]);
        }

        return $fields;
    }
}
