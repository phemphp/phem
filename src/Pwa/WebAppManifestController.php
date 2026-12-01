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

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the web app manifest at `phem.pwa.manifest_path`.
 */
final class WebAppManifestController
{
    public function __construct(
        private readonly WebAppManifest $manifest,
    ) {
    }

    public function __invoke(): Response
    {
        $response = new JsonResponse($this->manifest->members());
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $response->headers->set('Content-Type', 'application/manifest+json');

        return $response;
    }
}
