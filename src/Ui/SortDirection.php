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

/** The direction of a Sort: `asc` or `desc`. */
enum SortDirection: string
{
    case Ascending = 'asc';
    case Descending = 'desc';

    public function reversed(): self
    {
        return self::Ascending === $this ? self::Descending : self::Ascending;
    }

    /** The value of `aria-sort` on the sorted head of a table. */
    public function aria(): string
    {
        return self::Ascending === $this ? 'ascending' : 'descending';
    }
}
