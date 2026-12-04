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

namespace Phem;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The history of the browser after the user changes: a logout, a deleted account, another team.
 * clear() tells all the tabs of the browser to drop the copies of the pages that they keep in
 * memory (the Turbo cache), so the Back button does not show a private page again.
 *
 * A logout of a Symfony firewall clears the history with no code. A handler calls
 * `$reply->clearHistory()`, and other code (a controller, a `mount()`) injects this service.
 */
final class BrowserHistory implements ResetInterface
{
    private bool $clear = false;

    /**
     * Clears the history with the response of this request, also after a redirect.
     */
    public function clear(): void
    {
        $this->clear = true;
    }

    /**
     * True when the response of this request must clear the history.
     *
     * @internal
     */
    public function clears(): bool
    {
        return $this->clear;
    }

    /**
     * @internal
     */
    public function reset(): void
    {
        $this->clear = false;
    }
}
