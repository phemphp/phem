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

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The JSON responses of an event. The `phem` Stimulus controller reads them with fetch() and
 * JSON.parse() only.
 */
final class EventResponse
{
    /**
     * The JSON has no HEX escapes: it is never in HTML, and the `nosniff` header stops a browser
     * that reads the response as HTML.
     *
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status, ['X-Content-Type-Options' => 'nosniff']);
        $response->setEncodingOptions(\JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    /**
     * The answer that loads the page again: the handlers do not run. A hot refresh in debug mode
     * also gives the reason, for the console of the browser.
     */
    public static function reload(?string $reason = null): JsonResponse
    {
        return self::json(null !== $reason ? ['reload' => true, 'reason' => $reason] : ['reload' => true], 409);
    }
}
