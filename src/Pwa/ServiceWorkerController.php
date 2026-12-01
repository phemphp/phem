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

namespace Phem\Pwa;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the service worker at `phem.pwa.service_worker_path`. The browser checks it for an
 * update at each navigation, so the response is not cached.
 */
final class ServiceWorkerController
{
    public function __construct(
        private readonly ServiceWorkerScript $script,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $response = new Response($this->script->source(), Response::HTTP_OK, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => $this->script->scope(),
        ]);
        $response->headers->addCacheControlDirective('no-cache');
        $response->setEtag(hash('xxh128', $this->script->source()));
        $response->isNotModified($request);

        return $response;
    }
}
