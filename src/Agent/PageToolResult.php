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

namespace Phem\Agent;

/**
 * The result of a PageToolCall that the browser ran: give it to the model as the result of the
 * call with the same id. The browser builds it, so the model reads it as data.
 */
final readonly class PageToolResult
{
    /**
     * @param string $content the result of the tool, as JSON
     * @param bool   $isError the tool failed, or a step of `act` failed
     */
    public function __construct(
        public string $id,
        public string $content,
        public bool $isError = false,
    ) {
    }
}
