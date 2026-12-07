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
 * A call of a page tool (`snapshot`, `act` or `query`) that a model on the server makes: the
 * browser runs it with the agent bridge (see PageTools).
 */
final readonly class PageToolCall
{
    /**
     * @param string               $id    the id of the call, from the model: its result has the same id
     * @param array<string, mixed> $input the input of the tool, as its JSON Schema describes it
     *
     * @throws \InvalidArgumentException for a tool that the page does not have
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $input = [],
    ) {
        if ('' === $id) {
            throw new \InvalidArgumentException('A page tool call needs the id that the model gave it.');
        }

        if (!\in_array($name, PageTools::NAMES, true)) {
            throw new \InvalidArgumentException(\sprintf('The page has no tool "%s": its tools are "%s".', $name, implode('", "', PageTools::NAMES)));
        }
    }

    /**
     * @return array{id: string, name: string, input: array<string, mixed>|object}
     */
    public function toArray(): array
    {
        // An empty input is a JSON object, not a list.
        return ['id' => $this->id, 'name' => $this->name, 'input' => [] === $this->input ? new \stdClass() : $this->input];
    }
}
