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

namespace Phem\Upload;

use Phem\Http\SameOrigin;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Takes the uploads of the files of an input with `data-phem-upload`, before the event of the
 * files. The requests go to the URL of the page with the `X-Phem-Upload` header, so the access
 * rules of the page apply to them.
 */
final class UploadController
{
    /**
     * The header of an upload request.
     */
    public const HEADER = 'X-Phem-Upload';

    /**
     * The longest name or media type of a file.
     */
    private const MAX_NAME = 255;

    /**
     * @param ContainerInterface $modes the UploadMode services by their name: only the mode of a request is built
     */
    public function __construct(
        private readonly ContainerInterface $modes,
        private readonly int $maxUploadSize = 8388608,
        private readonly ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (!SameOrigin::check($request)) {
            throw new AccessDeniedHttpException('An upload must come from the same origin.');
        }

        $step = (string) $request->headers->get(self::HEADER);
        if ('start' === $step) {
            $this->consume($request);

            return self::json($this->start($request));
        }

        $chunks = $this->modes->has('chunked') ? $this->modes->get('chunked') : null;
        if (!$chunks instanceof ChunkedUploadMode) {
            throw new NotFoundHttpException('The upload is not there.');
        }

        return $chunks->chunk($step, $request);
    }

    /**
     * A JSON answer that no cache keeps.
     *
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Takes a start of the client from the rate limiter (the phem.upload_rate_limiter option):
     * each start reserves a place in the store until its first chunk.
     */
    private function consume(Request $request): void
    {
        if (null === $this->limiter) {
            return;
        }

        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(0, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many uploads. Try again later.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function start(Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            throw new BadRequestHttpException('An upload starts with the JSON {mode, name, type, size}.');
        }

        $name = $data['name'] ?? null;
        $type = $data['type'] ?? '';
        $size = $data['size'] ?? null;
        if (!\is_string($name) || '' === $name || \strlen($name) > self::MAX_NAME || !\is_string($type) || \strlen($type) > self::MAX_NAME || !\is_int($size) || $size < 0) {
            throw new BadRequestHttpException('An upload starts with the JSON {mode, name, type, size}.');
        }

        if (0 !== $this->maxUploadSize && $size > $this->maxUploadSize) {
            throw new HttpException(413, \sprintf('A file can have a maximum of %d bytes (the phem.max_upload_size option).', $this->maxUploadSize));
        }

        $mode = \is_string($data['mode'] ?? null) && $this->modes->has($data['mode']) ? $this->modes->get($data['mode']) : null;
        if (!$mode instanceof UploadMode) {
            throw new BadRequestHttpException('The mode of an upload is not valid: see the data-phem-upload attribute.');
        }

        return $mode->start($name, $type, $size, $data);
    }
}
