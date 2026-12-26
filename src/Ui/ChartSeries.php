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

/** A series of a Chart: the numbers of one key of the rows, with their label and their color. */
final readonly class ChartSeries
{
    /** The number of `--chart-*` colors in the theme. */
    public const int COLORS = 8;

    public function __construct(
        /** The key of the numbers in a row. */
        public string $key,
        public string $label,
        /** A CSS color. */
        public string $color,
        public ChartType $type,
        /** The name of its stack, or null when it starts at zero. */
        public ?string $stack = null,
    ) {
    }

    /**
     * The series of the `series` prop of a Chart.
     *
     * @param array<string, string|array{label?: string, color?: string, type?: ChartType|string, stack?: string|false}> $series
     *
     * @return list<self>
     */
    public static function all(array $series, ChartType $type, ChartStack $stack): array
    {
        $all = [];

        foreach ($series as $key => $options) {
            $options = \is_string($options) ? ['label' => $options] : $options;

            if ([] !== $unknown = array_diff(array_keys($options), ['label', 'color', 'type', 'stack'])) {
                throw new \InvalidArgumentException(\sprintf('The series "%s" of a Chart has an unknown option "%s". The options are "label", "color", "type" and "stack".', $key, reset($unknown)));
            }

            $own = $options['type'] ?? $type;
            $own = \is_string($own) ? ChartType::from($own) : $own;

            if ($own !== $type && (ChartType::Pie === $own || ChartType::Pie === $type)) {
                throw new \LogicException('A pie has one series: a series of another type needs its own Chart.');
            }

            // A line is a value, not a part of a total: it stacks only with its own `stack`.
            $group = $options['stack'] ?? (ChartStack::None === $stack || ($own !== $type) ? false : '');

            $all[] = new self((string) $key, $options['label'] ?? (string) $key, $options['color'] ?? self::color(\count($all)), $own, false === $group ? null : $group);
        }

        return $all;
    }

    /** The color of the theme for a place in a list. After the last color, all the places are gray. */
    public static function color(int $index): string
    {
        return $index < self::COLORS ? \sprintf('var(--chart-%d)', $index + 1) : 'var(--muted-foreground)';
    }
}
