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

namespace Phem\Tests\Runtime;

use Phem\State\StateJson;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page with `<Suspense>` boundaries, and the events that the browser sends it.
 */
trait LoadsPage
{
    private string $uri = '';
    private string $state = '';
    private string $signature = '';

    /**
     * The HTML of the page, and then of each answer.
     */
    private string $html = '';

    private function open(string $uri): void
    {
        $this->uri = $uri;
        $this->html = (string) $this->request('GET', $uri)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $this->html, $m), $this->html);
        [$this->state, $this->signature] = [html_entity_decode($m[1]), $m[2]];
    }

    /**
     * The answer of a load on the state of now, with the state that it left.
     *
     * @return array<string, mixed>
     */
    private function load(string ...$boundaries): array
    {
        $handlers = array_map($this->boundary(...), array_values($boundaries));
        $answer = $this->send(['handler' => $handlers, 'event' => ['type' => 'load']]);

        return ['handlers' => $handlers, 'state' => StateJson::apply($this->state, $answer['changes'])] + $answer;
    }

    /**
     * The load handler of the boundary with a fallback.
     */
    private function boundary(string $name): string
    {
        self::assertGreaterThan(0, preg_match_all('/<phem-suspense data-phem-load="([^"]+)"[^>]*><p id="'.$name.'-fallback"/', $this->html, $m), $name);

        return $m[1][0];
    }

    /**
     * @return array<string, mixed>
     */
    private function click(string $button): array
    {
        return $this->send(['handler' => $this->handler($button), 'event' => ['type' => 'click']]);
    }

    private function handler(string $button): string
    {
        self::assertGreaterThan(0, preg_match_all('/<button id="'.$button.'" data-phem-on-click="([^"]+)"/', $this->html, $m), $button);

        return $m[1][0];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function send(array $payload): array
    {
        $response = $this->response($payload);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(array $payload): Response
    {
        return $this->event($this->uri, $payload + ['state' => $this->state, 'signature' => $this->signature]);
    }

    /**
     * Takes the state and the HTML of an answer, as the browser does.
     *
     * @param array<string, mixed> $answer
     */
    private function update(array $answer): void
    {
        self::assertArrayHasKey('signature', $answer, json_encode($answer, \JSON_THROW_ON_ERROR));
        $this->signature = $answer['signature'];
        $this->state = StateJson::apply($this->state, $answer['changes']);
        $this->html .= $answer['streams'];
    }
}
