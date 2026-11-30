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

namespace Phem\Controller;

use Phem\Http\PageRenderer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a page (server-side) with its document (see Phem\Root).
 */
final class PageController
{
    public function __construct(
        private readonly PageRenderer $pages,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return $this->pages->response((string) $request->attributes->get('_phem_page'), $request);
    }
}
