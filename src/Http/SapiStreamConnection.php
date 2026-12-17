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
 * The connection of the web server (PHP-FPM, FrankenPHP): `connection_aborted()`. The script
 * keeps running after the browser leaves (see EventStream), so the handler can stop itself.
 */
final class SapiStreamConnection implements StreamConnection
{
    public function flush(): void
    {
        @ob_flush();
        flush();
    }

    public function isOpen(): bool
    {
        return 0 === connection_aborted();
    }
}
