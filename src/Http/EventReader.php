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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Reads the request of an event, and refuses a request that the `phem` Stimulus controller cannot
 * send: from another origin, with another content type, or too large.
 */
final class EventReader
{
    /**
     * @param int $maxUploadSize the `phem.max_upload_size` option: the maximum bytes of the files of an event together, 0 for no limit
     */
    public function __construct(
        private readonly EventBody $body = new EventBody(),
        private readonly int $maxUploadSize = 8388608,
    ) {
    }

    /**
     * @throws AccessDeniedHttpException         when the request comes from another origin
     * @throws UnsupportedMediaTypeHttpException when the body is not JSON or multipart
     * @throws BadRequestHttpException           when the JSON is not an event
     * @throws HttpException                     413 when the JSON or the files are too large
     */
    public function read(Request $request): EventPayload
    {
        if (!SameOrigin::check($request)) {
            throw new AccessDeniedHttpException('An event must come from the same origin.');
        }

        $multipart = EventBody::isMultipart($request);
        if ('json' !== $request->getContentTypeFormat() && !$multipart) {
            throw new UnsupportedMediaTypeHttpException('An event is JSON (Content-Type: application/json), or multipart/form-data with files.');
        }

        if ($multipart && [] === $request->request->all() && [] === $request->files->all()) {
            // PHP drops all the parts of a body larger than its post_max_size.
            throw new HttpException(413, 'An event with files is larger than the post_max_size option of PHP.');
        }

        $body = $this->body->json($request);
        if ($multipart && $this->filesAreTooLarge($request->files->all())) {
            throw new HttpException(413, \sprintf('The files of an event can have a maximum of %d bytes together (the phem.max_upload_size option).', $this->maxUploadSize));
        }

        $payload = EventPayload::fromJson($body);
        if ($multipart && null === $payload->state) {
            // A miss of the state cache would upload the files two times.
            throw new BadRequestHttpException('An event with files sends its state.');
        }

        return $payload;
    }

    /**
     * Whether the files are larger than `phem.max_upload_size` together.
     *
     * @param array<mixed> $files the files of the request, in their PHP shape
     */
    private function filesAreTooLarge(array $files): bool
    {
        return 0 !== $this->maxUploadSize && FileTree::size($files) > $this->maxUploadSize;
    }
}
