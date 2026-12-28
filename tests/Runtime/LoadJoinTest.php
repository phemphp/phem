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
use Phem\Tests\Fixtures\Renders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The loads of `<Suspense>` that end after other events changed the page, as the browser sends and
 * gets them (tests/Fixtures/app/src/Ui/Loads/).
 *
 * @phpstan-type Load array{handlers: list<string>, state: string, signature: string, streams: string}
 */
final class LoadJoinTest extends TestCase
{
    use FixtureApp;

    private string $uri = '';
    private string $state = '';
    private string $signature = '';

    /**
     * The HTML of the page, and then of each answer.
     */
    private string $html = '';

    protected function setUp(): void
    {
        Renders::reset();
        $this->open();
    }

    public function testALoadGoesInThePageThatAClickChanged(): void
    {
        $load = $this->load('report');
        $this->update($this->click('click'));
        Renders::reset();
        $answer = $this->join($load);

        self::assertSame('', $answer['streams'], 'the browser has the HTML of the load');
        self::assertSame([], Renders::$counts, 'the content does not render again');
        $this->update($answer);
        self::assertSame(1, $this->stateOf('clicks'));
        self::assertSame('data of 2026', $this->stateOf('data'));

        // The page goes on with the events of both.
        $this->update($this->click('like'));
        $this->update($this->click('click'));
        self::assertStringContainsString('Likes 1', $this->html);
        self::assertStringContainsString('Clicks 2', $this->html);
    }

    public function testTheContentGetsThePropsOfNow(): void
    {
        $load = $this->load('report');
        $this->update($this->click('next'));
        Renders::reset();
        $answer = $this->join($load);

        self::assertStringContainsString('Report of 2027', $answer['streams']);
        self::assertStringContainsString('data of 2026, shown for 2027', $answer['streams'], 'mount() does not run again, as after a change of a prop');
        self::assertStringNotContainsString('id="visits"', $answer['streams'], 'its props did not change');
        self::assertSame(['Sales' => 1], Renders::$counts);

        $this->update($answer);
        self::assertSame(2027, $this->stateOf('year'));
    }

    public function testABoundaryThatLeftThePageIsDropped(): void
    {
        $load = $this->load('report');
        $this->update($this->click('hide'));

        self::assertSame(['dropped' => true], $this->join($load));
    }

    public function testABoundaryThatTakesThePlaceOfTheLoadedOneGetsItsOwnContent(): void
    {
        $load = $this->load('first');
        self::assertStringContainsString('The first list', $load['streams']);
        $this->update($this->click('hide'));

        self::assertStringContainsString('The second list', $this->join($load)['streams'], 'with no key, the second boundary is the first one now');
    }

    public function testABoundaryLoadsOneTime(): void
    {
        $load = $this->load('report');
        $this->update($this->load('report'));

        self::assertSame(['dropped' => true], $this->join($load), 'the page has it');
    }

    public function testTheBoundariesOfOneRequestJoinOneByOne(): void
    {
        $load = $this->load('report', 'cart');
        $this->update($this->click('hide'));
        $this->update($this->join($load));

        self::assertSame(0, $this->stateOf('count'));
        self::assertStringNotContainsString('"data":', $this->state);
    }

    public function testTwoLoadsJoinInAnyOrder(): void
    {
        $report = $this->load('report');
        $cart = $this->load('cart');
        $this->update($cart);
        $this->update($this->join($report));

        self::assertSame(0, $this->stateOf('count'));
        self::assertSame('data of 2026', $this->stateOf('data'));

        // The boundary in the report loads then.
        $this->update($this->load('nested'));
        self::assertStringContainsString('Notes of 2026', $this->html);
    }

    public function testABoundaryInABoundaryJoins(): void
    {
        $this->update($this->load('report'));
        $load = $this->load('nested');
        $this->update($this->click('next'));
        $answer = $this->join($load);

        self::assertStringContainsString('Notes of 2027', $answer['streams']);
        $this->update($answer);
        self::assertSame(4, substr_count($this->state, '"status":"pending"'), 'the other boundaries');
    }

    public function testTheErrorSlotJoins(): void
    {
        $load = $this->load('chart');
        self::assertStringContainsString('No chart for 2026.', $load['streams']);
        $this->update($this->click('next'));
        $answer = $this->join($load);

        self::assertStringContainsString('No chart for 2027.', $answer['streams']);
        $this->update($answer);
        self::assertStringContainsString('"status":"failed"', $this->state);
    }

    public function testAComponentThatDidNotHearAnEventLoadsAgain(): void
    {
        $load = $this->load('cart', 'report');
        $click = $this->click('add');
        self::assertEquals(new \stdClass(), (object) $click['changes'], 'the change is not in the state of the page');
        self::assertNotSame([], $click['heard']);
        self::assertStringNotContainsString('Cart', implode('', $click['heard']), 'the browser does not get the names of the events');
        $this->update($click);

        $answer = $this->join($load, $click['heard']);
        self::assertSame([self::fiber($load['handlers'][1])], $answer['joined']);
        $this->update($answer);
        self::assertSame('data of 2026', $this->stateOf('data'), 'no component of the report listens to the event');
        self::assertStringNotContainsString('"count":', $this->state);

        $this->update($this->load('cart'));
        self::assertSame(1, $this->stateOf('count'));

        // Then the component hears its events, also when it came with a join.
        $this->update($this->click('add'));
        self::assertSame(2, $this->stateOf('count'));
    }

    public function testAComponentThatJoinedHearsItsEvents(): void
    {
        $load = $this->load('cart');
        $this->update($this->click('click'));
        $this->update($this->join($load));
        $this->update($this->click('add'));

        self::assertSame(1, $this->stateOf('count'));
    }

    public function testARefreshDuringTheLoadRendersTheContentAgain(): void
    {
        $load = $this->load('report');
        self::assertStringContainsString('Visits 0', $load['streams']);
        $refresh = $this->click('refresh');
        self::assertTrue($refresh['refreshed']);
        $this->update($refresh);
        Renders::$counts = [];

        $answer = $this->join($load, stale: [self::fiber($load['handlers'][0])]);
        self::assertStringContainsString('Visits 1', $answer['streams']);
        self::assertSame(['Sales' => 1, 'Visits' => 1], Renders::$counts);
    }

    public function testAPageWithNothingToLoadDoesNotGetTheNotesForALoad(): void
    {
        $this->update($this->load('report', 'first', 'second', 'cart', 'chart'));
        $this->update($this->load('nested'));

        self::assertArrayNotHasKey('refreshed', $this->click('refresh'));
        self::assertArrayNotHasKey('heard', $this->click('add'));
    }

    public function testTheBrowserSendsTheStatesOnlyWhenTheServerNeedsThem(): void
    {
        $this->update($this->click('fill'));
        $load = $this->load('report');
        $this->update($this->click('click'));

        $payload = $this->joinOf($load);
        $payload['load'] = ['signature' => $load['signature']];
        self::assertArrayHasKey('signature', $this->send(['state' => null] + $payload), 'the server has both states');

        $payload['load']['signature'] = strrev($load['signature']);
        $response = $this->response($payload);
        self::assertSame(409, $response->getStatusCode());
        self::assertSame('{"state":"required"}', $response->getContent());
    }

    public function testALoadThatIsNotValidIsDropped(): void
    {
        $load = $this->load('report');
        $this->update($this->click('click'));

        self::assertSame(['dropped' => true], $this->join([...$load, 'state' => str_replace('data of', 'more of', $load['state'])]), 'another state');
        self::assertSame(['dropped' => true], $this->join([...$load, 'signature' => $this->signature]), 'the signature of another state');

        [$state, $signature] = [$this->state, $this->signature];
        $this->open('/loads/coffee');
        $other = $this->load('report');
        [$this->uri, $this->state, $this->signature] = ['/loads/tea', $state, $signature];
        self::assertSame(['dropped' => true], $this->join($other), 'the page of another shop');
    }

    public function testOnlyABoundaryComesFromTheLoad(): void
    {
        $load = $this->load('report');
        $this->update($this->click('click'));

        // The page component: its state now does not go back.
        $page = $this->click('next');
        self::assertSame(['dropped' => true], $this->join(['handlers' => [$this->handler('next')], 'state' => StateJson::apply($this->state, $page['changes']), 'signature' => $page['signature'], 'streams' => '']));
        self::assertSame(['dropped' => true], $this->join([...$load, 'handlers' => ['phem000000000001.x']]));
    }

    public function testABodyWithAnInvalidLoadIsABadRequest(): void
    {
        $load = $this->load('report');

        foreach ([1, [], ['signature' => 1], ['signature' => 'x', 'state' => 1]] as $invalid) {
            $response = $this->response(['load' => $invalid] + $this->joinOf($load));
            self::assertSame(400, $response->getStatusCode());
        }
    }

    private function open(string $uri = '/loads/tea'): void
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
     * @param array<string, mixed> $load
     * @param list<string>         $heard
     * @param list<string>         $stale
     *
     * @return array<string, mixed>
     */
    private function join(array $load, array $heard = [], array $stale = []): array
    {
        $this->html .= $load['streams'];

        return $this->send(['stale' => $stale] + $this->joinOf($load, $heard));
    }

    /**
     * @param array<string, mixed> $load
     * @param list<string>         $heard
     *
     * @return array<string, mixed>
     */
    private function joinOf(array $load, array $heard = []): array
    {
        return ['handler' => $load['handlers'], 'event' => ['type' => 'load'], 'load' => ['state' => $load['state'], 'signature' => $load['signature'], 'heard' => $heard]];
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

    /**
     * The value of a property of one component of the page, in the state.
     */
    private function stateOf(string $property): mixed
    {
        self::assertSame(1, preg_match_all('/"'.$property.'":("[^"]*"|\w+)/', $this->state, $m), $this->state);

        return json_decode($m[1][0], false, 512, \JSON_THROW_ON_ERROR);
    }

    private static function fiber(string $handler): string
    {
        return strstr($handler, '.', true) ?: '';
    }
}
