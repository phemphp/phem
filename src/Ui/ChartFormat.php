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

/**
 * The texts of the numbers of a Chart. With no options and no locale, a number is `1,234.5`, and the
 * intl extension of PHP is not necessary.
 */
final readonly class ChartFormat
{
    private const array UNITS = ['', 'K', 'M', 'B', 'T'];

    /**
     * @param array{style?: string, currency?: string, minimumFractionDigits?: int, maximumFractionDigits?: int} $options
     */
    public function __construct(
        private array $options = [],
        private ?string $locale = null,
    ) {
    }

    public function value(float $value): string
    {
        return $this->isPlain() ? self::plain($value, 3) : $this->intl($value);
    }

    /** @return list<string> The texts of the ticks of an axis. */
    public function ticks(ChartScale $scale, bool $percent = false): array
    {
        $ticks = $scale->ticks();
        $decimals = $scale->decimals();

        if ($percent) {
            return array_map(static fn (float $tick): string => self::plain($tick, $decimals).'%', $ticks);
        }

        if (!$this->isPlain()) {
            // The ticks are round: they do not need the cents of the values.
            $decimals = 'percent' === ($this->options['style'] ?? null) ? max(0, $decimals - 2) : $decimals;

            return array_map(fn (float $tick): string => $this->intl($tick, ['minimumFractionDigits' => 0, 'maximumFractionDigits' => $decimals]), $ticks);
        }

        // One unit for the axis: 0, 5K, 10K.
        $highest = max(array_map(abs(...), $ticks ?: [0.0]));
        $unit = $highest < 10_000 ? 0 : min(\count(self::UNITS) - 1, (int) floor(log10($highest) / 3 + 1e-9));

        return array_map(static fn (float $tick): string => self::plain($tick / 1000 ** $unit, $decimals + 3 * $unit).(0.0 === $tick ? '' : self::UNITS[$unit]), $ticks);
    }

    private function isPlain(): bool
    {
        return [] === $this->options && null === $this->locale;
    }

    /** @param array{minimumFractionDigits?: int, maximumFractionDigits?: int} $digits */
    private function intl(float $value, array $digits = []): string
    {
        return (new ValueFormat([...['style' => 'decimal'], ...$this->options, ...$digits], $this->locale))->format($value, $value * 100);
    }

    /** The number with no zero at the end of its decimals. */
    private static function plain(float $value, int $decimals): string
    {
        $text = number_format($value, $decimals);

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
