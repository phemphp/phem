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
 * The geometry of a Chart, for its tooltip. A place is a percent of the plot, from its start and from its
 * top.
 */
interface ChartShape
{
    /** How the pointer finds a row: the `axis` value of the `phem-chart` controller. */
    public function axis(): string;

    /**
     * The place of the tooltip of a row.
     *
     * @return array{float, float}
     */
    public function anchor(int $row): array;

    /**
     * The place of the point of a value, or null when it has no point.
     *
     * @return array{float, float}|null
     */
    public function point(int $series, int $row): ?array;
}
