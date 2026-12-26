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

/** The text of a day in a CalendarValue. The `phem-calendar` controller writes the same texts. */
enum DateStyle: string
{
    /** `12/18/2026` */
    case Short = 'short';

    /** `Dec 18, 2026` */
    case Medium = 'medium';

    /** `December 18, 2026` */
    case Long = 'long';

    /** `Friday, December 18, 2026` */
    case Full = 'full';

    /** The ICU skeleton: the locale gives the order of the parts. */
    public function skeleton(): string
    {
        return match ($this) {
            self::Short => 'yMd',
            self::Medium => 'yMMMd',
            self::Long => 'yMMMMd',
            self::Full => 'yMMMMEEEEd',
        };
    }

    /** The format of `date()`, for no locale. */
    public function english(): string
    {
        return match ($this) {
            self::Short => 'n/j/Y',
            self::Medium => 'M j, Y',
            self::Long => 'F j, Y',
            self::Full => 'l, F j, Y',
        };
    }
}
