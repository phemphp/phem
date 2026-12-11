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

use Phem\EventListener\PreloadListener;
use Symfony\Component\HttpFoundation\Request;

/**
 * A request for a page that the user may never see: a prefetch of a link (Turbo, or the
 * browser), or a preload of a `phem:prefetch="mount"` link.
 *
 * @internal
 */
final class Prefetch
{
    public static function is(Request $request): bool
    {
        return 'prefetch' === $request->headers->get('X-Sec-Purpose')
            || 'prefetch' === $request->headers->get('Purpose')
            || $request->headers->has(PreloadListener::HEADER);
    }
}
