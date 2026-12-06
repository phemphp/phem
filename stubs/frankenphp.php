<?php

// The functions of the FrankenPHP SAPI, for PHPStan.

/**
 * @param string|list<string> $topics
 */
function mercure_publish(string|array $topics, string $data = '', bool $private = false, ?string $id = null, ?string $type = null, ?int $retry = null): string
{
}

/**
 * Sends the headers with an informational status, such as `103 Early Hints`.
 */
function headers_send(int $status = 200): int
{
}
