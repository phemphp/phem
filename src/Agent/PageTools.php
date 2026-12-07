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

use Phem\Event;
use Phem\Reply;

/**
 * The page tools for a model on the server: the model reads and changes the page of the user with
 * the agent bridge of the browser (`serveTools()` of phem_agent.js).
 *
 * 1. Give definitions() to the model as its tools.
 * 2. Send the tool calls of the model to the browser with call(): the `agent-tools` browser event.
 * 3. The browser runs them, and sends the results to the `onCall` handler of the component:
 *    results() reads them from the event.
 */
final class PageTools
{
    /**
     * The name of the browser event of the calls.
     */
    public const string EVENT = 'agent-tools';

    /**
     * The names of the tools.
     */
    public const array NAMES = ['snapshot', 'act', 'query'];

    /**
     * The same tools as the `agentTools` of the browser (assets/dist/phem_agent_tools.json).
     */
    private const string DEFINITIONS = __DIR__.'/../../assets/dist/phem_agent_tools.json';

    /**
     * @var list<array{name: string, description: string, inputSchema: array<string, mixed>}>|null
     */
    private static ?array $definitions = null;

    /**
     * The tools for the model: their names, descriptions and JSON Schemas (`inputSchema`). Rename
     * the keys when the SDK of your model wants other names (`input_schema`, `parameters`).
     *
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public static function definitions(): array
    {
        return self::$definitions ??= json_decode((string) file_get_contents(self::DEFINITIONS), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * Sends the calls to the browser, with the reply of the handler. The browser runs them after
     * the morph, in order, and sends the results to the `onCall` handler of the component.
     */
    public static function call(Reply $reply, PageToolCall ...$calls): void
    {
        if ([] === $calls) {
            return;
        }

        $reply->dispatch(self::EVENT, ['calls' => array_map(static fn (PageToolCall $call): array => $call->toArray(), $calls)]);
    }

    /**
     * The results of the calls with the ids of `$pending`, from the `phem:call` event of the
     * browser, in the order of `$pending`. The browser builds the detail: a result with another id
     * does not count, and a call with no result gets an error result, so the model gets a result
     * for each of its calls.
     *
     * @param list<string> $pending the ids of the calls that the handler sent
     *
     * @return list<PageToolResult>
     */
    public static function results(Event $event, array $pending): array
    {
        $given = [];

        foreach (\is_array($event->detail['results'] ?? null) ? $event->detail['results'] : [] as $result) {
            if (!\is_array($result) || !\is_string($result['id'] ?? null) || !\is_string($result['content'] ?? null)) {
                continue;
            }

            $given[$result['id']] ??= new PageToolResult($result['id'], $result['content'], true === ($result['isError'] ?? false));
        }

        $results = [];

        foreach ($pending as $id) {
            $results[] = $given[$id] ?? new PageToolResult($id, '{"error":"The page sent no result for this call."}', true);
        }

        return $results;
    }
}
