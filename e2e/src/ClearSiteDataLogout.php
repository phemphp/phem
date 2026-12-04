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
namespace App;

use Phem\BrowserHistory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * A logout with `Clear-Site-Data: "cookies"`, as `logout.clear_site_data` of a Symfony firewall
 * sends it (see HistoryTest): the cookie of BrowserHistory must stay for the next page.
 */
final class ClearSiteDataLogout
{
    public function __construct(private readonly BrowserHistory $history)
    {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $request->getSession()->invalidate();
        $this->history->clear();

        return new RedirectResponse('/history/login', headers: ['Clear-Site-Data' => '"cookies"']);
    }
}
