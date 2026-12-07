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

use Phem\State\PersistedState;
use Phem\State\StateCodec;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The persistent layouts of tests/Fixtures/app/src/Ui/Persist/PersistPages.phem: a visit with the
 * X-Phem-Persist header keeps their state (see Phem\Rendering\PersistentLayout).
 */
final class PersistentLayoutTest extends TestCase
{
    use FixtureApp;

    private const LAYOUT = 'App\\Ui\\Persist\\PersistLayout';

    public function testThePersistentComponentHasItsIdentityAndItsSignedState(): void
    {
        $element = $this->layoutElement($this->html('/persist/one'));

        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistLayout"', $element);
        self::assertMatchesRegularExpression('/ data-phem-persist-state="\{\n&quot;collapsed&quot;:false,\n&quot;hidden&quot;:0,\n&quot;mounts&quot;:1\n\}\|[0-9a-f]{32}\.\d+\.[0-9a-f]{64}"/', $element);
        self::assertSame(['collapsed' => false, 'hidden' => 0, 'mounts' => 1], $this->persisted()->decode(self::LAYOUT, $this->persistState($element), null), 'a value that the server takes back');
    }

    public function testAVisitWithTheHeaderRestoresTheStateAndTakesTheNewProps(): void
    {
        $html = $this->html('/persist/two', $this->header([self::LAYOUT => ['collapsed' => true, 'mounts' => 7]]));

        self::assertStringContainsString('<nav class="collapsed">', $html, 'the state of the header');
        self::assertStringContainsString('<span class="mounts">Mounts 7</span>', $html, 'mount() does not run');
        self::assertStringContainsString('<h2>Two</h2>', $html, 'the new prop');
        self::assertStringContainsString('<p id="page">Two</p>', $html, 'the new page part');
        self::assertStringContainsString('&quot;collapsed&quot;:true', $this->layoutElement($html), 'the element has the restored state');
    }

    public function testAStateThatTheClassCannotTakeStartsTheLayoutFresh(): void
    {
        // A value of before a deploy: `mounts` was a string.
        $html = $this->html('/persist/two', $this->header([self::LAYOUT => ['collapsed' => true, 'mounts' => 'seven']]));

        self::assertStringContainsString('<nav class="expanded">', $html, 'the initial state');
        self::assertStringContainsString('<span class="mounts">Mounts 1</span>', $html, 'mount() runs');
        self::assertStringContainsString('<p id="page">Two</p>', $html);
    }

    public function testOnlyTheFirstFiberOfTheIdentityGetsTheState(): void
    {
        $html = $this->html('/persist/twice', $this->header([self::LAYOUT => ['collapsed' => true, 'mounts' => 7]]));

        self::assertSame(1, substr_count($html, '<nav class="collapsed">'));
        self::assertLessThan(strpos($html, '<h2>Second</h2>'), strpos($html, '<nav class="collapsed">'), 'the first layout');
        self::assertStringContainsString('<span class="mounts">Mounts 1</span>', $html, 'the second one mounts');
    }

    public function testAKeyedLayoutGetsOnlyTheStateOfItsKey(): void
    {
        $html = $this->html('/persist/keyed', $this->header([self::LAYOUT.'@b' => ['collapsed' => true], self::LAYOUT => ['mounts' => 9]]));

        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistLayout@a"', $html);
        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistLayout@b"', $html);
        self::assertSame(1, substr_count($html, '<nav class="collapsed">'));
        self::assertLessThan(strpos($html, '<nav class="collapsed">'), strpos($html, '<h2>A</h2>'), 'the layout with the key "b"');
        self::assertStringNotContainsString('Mounts 9', $html, 'no key is another identity');
    }

    public function testAWrongOrOldSignatureIsIgnored(): void
    {
        $value = $this->persisted()->encode(self::LAYOUT, ['collapsed' => true]);
        $old = new PersistedState(new StateCodec($this->secret(), 3600, false, static fn (): int => time() - 7200))->encode(self::LAYOUT, ['collapsed' => true]);
        $other = $this->persisted()->encode('App\\Ui\\Persist\\Other', ['collapsed' => true]);

        $headers = [
            'a wrong MAC' => rawurlencode(self::LAYOUT).'='.rawurlencode(substr($value, 0, -4).'0000'),
            'an expired signature' => rawurlencode(self::LAYOUT).'='.rawurlencode($old),
            'a value of another class' => rawurlencode(self::LAYOUT).'='.rawurlencode($other),
        ];

        self::assertStringContainsString('<nav class="collapsed">', $this->html('/persist/two', [PersistedState::HEADER => rawurlencode(self::LAYOUT).'='.rawurlencode($value)]), 'the valid value');

        foreach ($headers as $case => $header) {
            self::assertStringContainsString('<nav class="expanded">', $this->html('/persist/two', [PersistedState::HEADER => $header]), $case);
        }
    }

    public function testAHeaderAboveTheLimitIsIgnored(): void
    {
        $header = $this->header([self::LAYOUT => ['collapsed' => true]])[PersistedState::HEADER];
        $header .= ', x='.str_repeat('y', PersistedState::MAX_HEADER - \strlen($header) - 3);

        self::assertSame(PersistedState::MAX_HEADER + 1, \strlen($header));
        self::assertStringContainsString('<nav class="expanded">', $this->html('/persist/two', [PersistedState::HEADER => $header]));
    }

    public function testAModalRequestAndACachedPageIgnoreTheHeader(): void
    {
        $header = $this->header([self::LAYOUT => ['collapsed' => true]]);

        self::assertStringContainsString('<nav class="expanded">', $this->html('/persist/two', $header + ['X-Phem-Modal' => '1']), 'a modal route');

        $cached = $this->html('/persist/cached', $header);
        self::assertStringContainsString('<nav class="expanded">', $cached, 'a page with #[Cache]');
        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistLayout"', $cached, 'the client keeps the element');
        self::assertStringNotContainsString('data-phem-persist-state', $cached, 'a shared cache keeps no state of a visitor');
    }

    public function testTheResponseOfAPageWithAPersistentComponentVariesOnTheHeader(): void
    {
        self::assertContains(PersistedState::HEADER, $this->visit('/persist/two', $this->header([self::LAYOUT => ['collapsed' => true]]))->getVary());
        self::assertContains(PersistedState::HEADER, $this->visit('/persist/two')->getVary(), 'a request with no header gets the fresh layout: a cache must not give it to a visit');
        self::assertNotContains(PersistedState::HEADER, $this->visit('/persist/none', $this->header([self::LAYOUT => ['collapsed' => true]]))->getVary(), 'a page with no persistent component');
        self::assertNotContains(PersistedState::HEADER, $this->visit('/persist/cached', $this->header([self::LAYOUT => ['collapsed' => true]]))->getVary(), 'a page with #[Cache] ignores the header');
    }

    public function testAComponentWithNoStateMountsOnEachVisit(): void
    {
        $html = $this->html('/persist/stateless', $this->header(['App\\Ui\\Persist\\PersistStatelessLayout' => []]));

        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistStatelessLayout"', $html, 'the client keeps the element');
        self::assertStringNotContainsString('data-phem-persist-state', $html, 'no state to send');
        self::assertStringContainsString('<a>Inbox</a><a>Settings</a>', $html, 'mount() runs: an empty state is not a restored state');
    }

    public function testAComponentWithAFeedStartsAgainOnEachVisit(): void
    {
        $html = $this->html('/persist/feed', $this->header(['App\\Ui\\Persist\\PersistFeedLayout' => ['open' => true]]));

        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistFeedLayout"', $html);
        self::assertStringNotContainsString('data-phem-persist-state', $html, 'the request of a visit has no items: no state to keep');
        self::assertMatchesRegularExpression('/<ul [^>]*data-phem-feed[^>]*><li[^>]*>/', $html, 'mount() adds the first items');
    }

    public function testAnEventSignsTheValuesOfTheHeaderAgain(): void
    {
        $html = $this->html('/persist/one');
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/<button class="bump" data-phem-on-click="([^"]+)"/', $html, $bump));

        $old = new PersistedState(new StateCodec($this->secret(), 3600, false, static fn (): int => time() - 3000))->encode(self::LAYOUT, ['collapsed' => true]);
        $header = rawurlencode(self::LAYOUT).'='.rawurlencode($old).', '.rawurlencode('App\\Ui\\Persist\\Other').'='.rawurlencode(substr($old, 0, -4).'0000');
        $response = $this->event('/persist/one', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $bump[1], 'event' => ['type' => 'click']], ['HTTP_X_PHEM_PERSIST' => $header]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $persist = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)['persist'] ?? null;
        self::assertIsArray($persist);
        self::assertSame([self::LAYOUT], array_keys($persist), 'only the valid values');
        self::assertSame(['collapsed' => true], $this->persisted()->decode(self::LAYOUT, $persist[self::LAYOUT], null), 'the same state');
        self::assertGreaterThan((int) explode('.', substr($old, strrpos($old, '|') + 1))[1], (int) explode('.', substr($persist[self::LAYOUT], strrpos($persist[self::LAYOUT], '|') + 1))[1], 'a new time (after the shape)');

        $response = $this->event('/persist/one', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $bump[1], 'event' => ['type' => 'click']]);
        self::assertArrayNotHasKey('persist', json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR), 'no header: no values');
    }

    public function testARequestOfAnotherMethodWithTheHeaderRestoresTheState(): void
    {
        // A Turbo form sends the header, and its redirect keeps it.
        $server = ['HTTP_X_PHEM_PERSIST' => $this->header([self::LAYOUT => ['collapsed' => true]])[PersistedState::HEADER]];

        $response = $this->request('POST', '/persist/two', null, $server);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('<nav class="collapsed">', (string) $response->getContent());
    }

    public function testAFunctionLayoutHasOnlyItsIdentity(): void
    {
        $html = $this->html('/persist/function');

        self::assertMatchesRegularExpression('/<div class="function-layout" data-phem-c="phem[0-9a-f]{12}" data-phem-persist="App\\\\Ui\\\\Persist\\\\PersistFunctionLayout"><p id="page">Function<\/p><\/div>/', $html);
        self::assertStringNotContainsString('data-phem-persist-state', $html);
    }

    public function testAnEventThatChangesOnlyTheStateSendsTheNewAttributes(): void
    {
        $html = $this->html('/persist/one');
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/<button class="bump" data-phem-on-click="([^"]+)"/', $html, $bump));
        self::assertSame(1, preg_match('/<button class="toggle" data-phem-on-click="([^"]+)"/', $html, $toggle));

        $streams = $this->streams('/persist/one', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $bump[1], 'event' => ['type' => 'click']]);

        self::assertStringContainsString('data-phem-persist="App\Ui\Persist\PersistLayout"', $streams);
        self::assertSame(1, preg_match('/data-phem-persist-state="([^"]+)"/', $streams, $state));
        self::assertSame(['collapsed' => false, 'hidden' => 1, 'mounts' => 1], $this->persisted()->decode(self::LAYOUT, html_entity_decode($state[1]), null));

        // A state that the markup shows: the element goes with its new attributes too.
        $streams = $this->streams('/persist/one', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $toggle[1], 'event' => ['type' => 'click']]);
        self::assertStringContainsString('<nav class="collapsed">', $streams);
        self::assertStringContainsString('&quot;collapsed&quot;:true', $streams);
    }

    public function testAPersistentComponentOutsideTheRootIsAnError(): void
    {
        foreach (['/persist/outside' => '<PersistBadge>', '/persist/root' => '<PersistDocument>'] as $uri => $component) {
            try {
                $this->fixtureKernel()->handle(Request::create($uri), HttpKernelInterface::MAIN_REQUEST, false);
                self::fail(\sprintf('"%s" renders.', $uri));
            } catch (\Throwable $e) {
                for (; !$e instanceof \LogicException && null !== $e->getPrevious(); $e = $e->getPrevious()) {
                }

                self::assertInstanceOf(\LogicException::class, $e, $uri);
                self::assertStringStartsWith($component.' is persistent, but it renders outside the <Root> of the page', $e->getMessage(), $uri);
            }
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function visit(string $uri, array $headers = []): Response
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->request('GET', $uri, null, $server);
    }

    /**
     * @param array<string, string> $headers
     */
    private function html(string $uri, array $headers = []): string
    {
        $response = $this->visit($uri, $headers);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return (string) $response->getContent();
    }

    /**
     * The header of a visit, as the client sends it.
     *
     * @param array<string, array<string, mixed>> $states identity => state
     *
     * @return array<string, string>
     */
    private function header(array $states): array
    {
        $entries = [];
        foreach ($states as $identity => $state) {
            $entries[] = rawurlencode($identity).'='.rawurlencode($this->persisted()->encode($identity, $state));
        }

        return [PersistedState::HEADER => implode(', ', $entries)];
    }

    /** @param array<string, mixed> $payload */
    private function streams(string $uri, array $payload): string
    {
        $response = $this->event($uri, $payload);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)['streams'];
    }

    private function layoutElement(string $html): string
    {
        self::assertSame(1, preg_match('/<div class="layout"[^>]*>/', $html, $m));

        return $m[0];
    }

    private function persistState(string $element): string
    {
        self::assertSame(1, preg_match('/data-phem-persist-state="([^"]+)"/', $element, $m));

        return html_entity_decode($m[1]);
    }

    private function persisted(): PersistedState
    {
        return $this->service('phem.persisted_state', PersistedState::class);
    }

    private function secret(): string
    {
        $secret = $this->fixtureKernel()->getContainer()->getParameter('kernel.secret');
        self::assertIsString($secret);

        return $secret;
    }
}
