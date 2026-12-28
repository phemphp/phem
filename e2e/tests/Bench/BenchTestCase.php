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

namespace App\Tests\Bench;

use App\Tests\E2eTestCase;

/**
 * A browser benchmark (`make bench-browser`): it prints a table with the median of its runs.
 */
abstract class BenchTestCase extends E2eTestCase
{
    /**
     * @param non-empty-list<array<string, int|float>> $runs
     *
     * @return array<string, int|float>
     */
    protected static function median(array $runs): array
    {
        $median = [];

        foreach (array_keys($runs[0]) as $metric) {
            $values = array_column($runs, $metric);
            sort($values);
            $median[$metric] = $values[intdiv(\count($values), 2)];
        }

        return $median;
    }

    /**
     * @param list<array<string, int|float>> $rows
     */
    protected static function report(string $title, array $rows): void
    {
        self::assertNotEmpty($rows);

        $lines = ['', $title, ''];
        $lines[] = '| '.implode(' | ', array_keys($rows[0])).' |';
        $lines[] = '|'.str_repeat('---:|', \count($rows[0]));

        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', array_map(static fn (int|float $v): string => \is_float($v) ? number_format($v) : (string) $v, $row)).' |';
        }

        fwrite(\STDERR, implode("\n", $lines)."\n\n");
    }
}
