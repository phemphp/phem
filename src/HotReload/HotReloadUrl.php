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

namespace Phem\HotReload;

/**
 * The hot reload stream of `phemc watch`, from the file that the watcher writes in the build dir
 * (`hot.json`): its URL for the browser, the id of its run and the id of its last message. A file
 * of a watcher that does not run any more (no answer on its address) gives null: the page does not
 * try to connect.
 *
 * @internal
 */
final class HotReloadUrl
{
    public function __construct(
        private readonly string $file,
        private readonly float $timeout = 0.05,
    ) {
    }

    /**
     * @return array{url: string, run: string, id: int}|null
     */
    public function current(): ?array
    {
        $json = is_file($this->file) ? @file_get_contents($this->file) : false;
        $data = false !== $json ? json_decode($json, true) : null;
        if (!\is_array($data) || !\is_string($data['url'] ?? null) || !\is_string($data['listen'] ?? null) || !\is_string($data['run'] ?? null) || !\is_int($data['id'] ?? null)) {
            return null;
        }

        if (1 !== preg_match('~\Ahttps?://[^\s"\'<>]+\z~', $data['url']) || !$this->listens($data['listen'])) {
            return null;
        }

        return ['url' => $data['url'], 'run' => $data['run'], 'id' => $data['id']];
    }

    /**
     * Whether the watcher answers on its address: a refused connection fails at once.
     */
    private function listens(string $address): bool
    {
        $socket = @stream_socket_client('tcp://'.$address, $code, $message, $this->timeout);
        if (false === $socket) {
            return false;
        }

        fclose($socket);

        return true;
    }
}
