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

use Phem\Handler\HandlerFingerprint;
use Phem\Test\Internal\StreamedContent;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subject of the #[IsGranted] of a page is a #[Path] prop: the entity of the route value,
 * for the render of the page and for its events (see PageIsGrantedListener). The users of the
 * fixture app log in with HTTP Basic, and ScientistVoter gives them their own scientist
 * (tests/Fixtures/app/src/Ui/Access/GrantedScientistPage.phem).
 */
final class PageIsGrantedTest extends TestCase
{
    private const PAGE = 'App\\Ui\\Access\\GrantedScientistPage';

    private TestKernel $kernel;

    /**
     * The cookies of the last responses, for the next request: the session of the user.
     *
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->kernel = new TestKernel('security', true);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testTheSubjectOfThePageIsTheEntityOfItsPathProp(): void
    {
        $this->login('Ada');
        $response = $this->request('GET', '/granted/scientists/Ada');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('>Ada: 0</button>', (string) $response->getContent());

        self::assertSame(403, $this->request('GET', '/granted/scientists/Marie')->getStatusCode(), 'the voter gets the scientist of the URL');
    }

    public function testAnAnonymousUserGoesToTheEntryPointOfTheFirewall(): void
    {
        $response = $this->request('GET', '/granted/scientists/Ada');

        self::assertSame(401, $response->getStatusCode());
        self::assertTrue($response->headers->has('WWW-Authenticate'), 'the entry point of HTTP Basic, as a login form would redirect');
    }

    public function testAnEntityThatDoesNotExistIsA404(): void
    {
        $this->login('Ada');

        self::assertSame(404, $this->request('GET', '/granted/scientists/Nobody')->getStatusCode());
    }

    public function testTheEventsOfThePageHaveTheSameCheck(): void
    {
        $this->login('Ada');
        $payload = $this->clickPayload('/granted/scientists/Ada', self::PAGE, 'like');

        $response = $this->event('/granted/scientists/Ada', $payload);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Ada: 1', (string) $response->getContent(), 'the handler runs');

        $response = $this->event('/granted/scientists/Nobody', $payload);
        self::assertSame(409, $response->getStatusCode(), 'an entity that does not exist: the browser loads the page again, and gets the 404');
        self::assertSame('{"reload":true}', $response->getContent());

        $this->login('Marie');
        self::assertSame(403, $this->event('/granted/scientists/Ada', $payload)->getStatusCode(), 'the handler does not run');

        $this->login(null);
        self::assertSame(401, $this->event('/granted/scientists/Ada', $payload)->getStatusCode());
    }

    public function testTheSubjectOfAFunctionPageIsAParameter(): void
    {
        $this->login('Marie');
        $response = $this->request('GET', '/granted/scientist-cards/Marie');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('>Marie</p>', (string) $response->getContent());

        self::assertSame(403, $this->request('GET', '/granted/scientist-cards/Ada')->getStatusCode());
    }

    public function testTheMountOfAClassPageGetsTheCurrentUser(): void
    {
        $this->login('Ada');
        $response = $this->request('GET', '/granted/me');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<p id="me">Hello Ada</p>', (string) $response->getContent());
        self::assertMatchesRegularExpression('#<span id="greeting" data-phem-c="phem[0-9a-f]{12}">Ada 0</span>#', (string) $response->getContent());

        $this->login(null);
        $response = $this->request('GET', '/granted/me');
        self::assertSame(401, $response->getStatusCode(), 'no user for #[CurrentUser]: the entry point of the firewall');
        self::assertTrue($response->headers->has('WWW-Authenticate'));
    }

    public function testTheMountOfAComponentGetsTheCurrentUserDuringAnEvent(): void
    {
        $this->login('Ada');
        $payload = $this->clickPayload('/granted/me', 'App\\Ui\\Access\\CurrentUserPage', 'tick');
        $response = $this->event('/granted/me', $payload);
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertMatchesRegularExpression('#<span id="greeting" data-phem-c="phem[0-9a-f]{12}">Ada 1</span>#', $data['streams'], 'the child mounts again with the user of the event request');
    }

    public function testAnAsyncHandlerRunsWithTheSessionClosedAndTheUserStays(): void
    {
        $this->login('Ada');
        $html = (string) $this->request('GET', '/reports/2026')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $state));
        self::assertSame(1, preg_match('/<button id="session" data-phem-on-click="([^"]+)"/', $html, $handler));

        $response = $this->event('/reports/2026', [
            'state' => html_entity_decode($state[1]),
            'signature' => $state[2],
            'handler' => $handler[1],
            'event' => ['type' => 'click'],
            'async' => '0123456789abcdef01234567',
        ]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame([['name' => 'session', 'detail' => ['started' => false]]], json_decode((string) $response->getContent(), true)['events']);
        self::assertStringContainsString('Ada 0', (string) $this->request('GET', '/granted/me')->getContent(), 'the session still has the user');
    }

    public function testAStreamedAsyncHandlerGetsTheUserWithTheSessionClosed(): void
    {
        $this->login('Ada');
        $html = (string) $this->request('GET', '/async-chat')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $state));
        self::assertSame(1, preg_match('/<button id="greet" data-phem-on-click="([^"]+)"/', $html, $handler));

        $response = $this->event('/async-chat', [
            'state' => html_entity_decode($state[1]),
            'signature' => $state[2],
            'handler' => $handler[1],
            'event' => ['type' => 'click'],
            'async' => '0123456789abcdef01234567',
        ]);

        self::assertSame([], $response->headers->getCookies());
        self::assertStringContainsString('"text":"Hello Ada"', StreamedContent::of($response));
        self::assertStringContainsString('Ada 0', (string) $this->request('GET', '/granted/me')->getContent(), 'the session still has the user');
    }

    /**
     * Starts a session of a user with HTTP Basic (the password is the name in lowercase), or of
     * no user. The next requests send its cookie, as a browser does after a login.
     */
    private function login(?string $user): void
    {
        $this->cookies = [];
        if (null === $user) {
            return;
        }

        $response = $this->request('GET', '/flash/shop', server: ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => strtolower($user)]);
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * The JSON data of a click on a method of the page, with the state of its render.
     *
     * @return array<string, mixed>
     */
    private function clickPayload(string $uri, string $page, string $method): array
    {
        $html = (string) $this->request('GET', $uri)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));

        // The handler is in the <Root> of the document (a template component, with no fiber).
        $handler = 'phem'.substr(hash('xxh128', '/'.$page.'#0/Phem\\Root#0'), 0, 12).'.'.new HandlerFingerprint()->of(new $page()->{$method}(...));

        return [
            'state' => html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5),
            'signature' => html_entity_decode($m[2], \ENT_QUOTES | \ENT_HTML5),
            'handler' => $handler,
            'event' => ['type' => 'click'],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function event(string $uri, array $payload): Response
    {
        return $this->request('POST', $uri, json_encode($payload, \JSON_THROW_ON_ERROR), ['HTTP_X_PHEM_EVENT' => '1', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    /**
     * Handles a request like a server, with the cookies of the last responses.
     *
     * @param array<string, string> $server
     */
    private function request(string $method, string $uri, ?string $body = null, array $server = []): Response
    {
        $request = Request::create($uri, $method, cookies: $this->cookies, server: $server + ['CONTENT_TYPE' => 'application/json'], content: $body);
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }
}
