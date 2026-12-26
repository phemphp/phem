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

/** The CSS of the bars of a Chart. */
final class ChartStyle
{
    /**
     * The place of a bar in its band. A bar that touches the next one of its stack leaves a space of
     * 2 px.
     *
     * @param array{start: float, size: float, negative: bool, last: bool} $bar
     */
    public static function bar(array $bar, bool $horizontal): string
    {
        [$start, $size] = [round($bar['start'], 3).'%', round($bar['size'], 3).'%'];

        if (!$bar['last']) {
            $size = 'max(1px, '.$size.' - 2px)';
            $start = $bar['negative'] ? 'calc('.$start.' + 2px)' : $start;
        }

        return $horizontal
            ? \sprintf('inset-inline-start: %s; width: %s', $start, $size)
            : \sprintf('bottom: %s; height: %s', $start, $size);
    }

    /**
     * The classes of a bar: only the end of a stack is round. The start is at zero.
     *
     * @param array{negative: bool, last: bool} $bar
     */
    public static function end(array $bar, bool $horizontal): string
    {
        $side = $horizontal ? 'inset-y-0' : 'inset-x-0';

        if (!$bar['last']) {
            return $side;
        }

        return $side.' '.match (true) {
            $horizontal => $bar['negative'] ? 'rounded-s-[min(var(--radius),4px)]' : 'rounded-e-[min(var(--radius),4px)]',
            default => $bar['negative'] ? 'rounded-b-[min(var(--radius),4px)]' : 'rounded-t-[min(var(--radius),4px)]',
        };
    }
}
