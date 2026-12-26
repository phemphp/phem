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

namespace Phem\Ui;

/** The rows of a Chart: a category (a month, a product) with a number for each series. */
final readonly class ChartRows
{
    /**
     * @param list<string>           $categories
     * @param list<list<float|null>> $values     The numbers of each series, by row. Null is no value.
     */
    private function __construct(
        public array $categories,
        public array $values,
    ) {
    }

    /**
     * @param iterable<array<string, mixed>|object> $data   arrays, or objects with public properties
     * @param list<ChartSeries>                     $series
     */
    public static function of(iterable $data, string $category, array $series): self
    {
        $categories = [];
        $values = array_fill(0, \count($series), []);

        foreach ($data as $row) {
            $categories[] = self::text(self::field($row, $category));

            foreach ($series as $index => $one) {
                $values[$index][] = self::number(self::field($row, $one->key));
            }
        }

        return new self($categories, $values);
    }

    /** The value of a key of a row, or null. */
    public static function field(mixed $row, string $key): mixed
    {
        if (\is_object($row) && !$row instanceof \ArrayAccess) {
            return $row->{$key} ?? null;
        }

        return $row[$key] ?? null;
    }

    public static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof \BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }

    /** A number, also from a text: a database gives a decimal as a text. */
    private static function number(mixed $value): ?float
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if (!is_numeric($value)) {
            throw new \InvalidArgumentException(\sprintf('A value of a Chart must be a number or null, "%s" given.', get_debug_type($value)));
        }

        return is_finite((float) $value) ? (float) $value : null;
    }
}
