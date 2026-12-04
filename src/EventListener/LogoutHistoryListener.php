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

namespace Phem\EventListener;

use Phem\BrowserHistory;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Clears the history of the browser at the logout of a Symfony firewall: the Back button does
 * not show the pages of the user again.
 */
final class LogoutHistoryListener
{
    public function __construct(
        private readonly BrowserHistory $history,
    ) {
    }

    public function onLogout(LogoutEvent $event): void
    {
        $this->history->clear();
    }
}
