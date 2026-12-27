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

namespace Phem\Rendering;

/**
 * A chunk of a `#[Streamed]` handler (see Phem\ReplyStream): text or HTML for the
 * `phem:stream="<target>"` element of a component (`data-phem-stream="<fiber>.<target>"`), at the end of the element or in the place of
 * its content.
 *
 * @internal
 */
final class StreamChunk
{
    /**
     * @param string $fiber   the id of the component with the element
     * @param string $target  the name of the element (`phem:stream="answer"`)
     * @param string $content the text, or the HTML when $html is true
     * @param bool   $html    whether the content is HTML (a Node), not text
     * @param bool   $replace whether the content replaces the content of the element
     */
    public function __construct(
        public readonly string $fiber,
        public readonly string $target,
        public readonly string $content,
        public readonly bool $html = false,
        public readonly bool $replace = false,
    ) {
    }

    /**
     * The data of the `chunk` frame of the response (see Phem\Http\EventStream).
     *
     * @return array{fiber: string, target: string, text?: string, html?: string, replace?: true}
     */
    public function toArray(): array
    {
        $data = ['fiber' => $this->fiber, 'target' => $this->target];
        $data[$this->html ? 'html' : 'text'] = $this->content;

        if ($this->replace) {
            $data['replace'] = true;
        }

        return $data;
    }
}
