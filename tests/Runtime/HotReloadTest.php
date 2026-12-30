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

use Phem\HotReload\HotDocument;
use Phem\HotReload\HotDocuments;
use Phem\HotReload\HotOpcache;
use Phem\HotReload\HotReloadUrl;
use Phem\Http\EventPayload;
use Phem\State\StateCodec;
use Phem\Test\Internal\StreamedContent;
use Phem\Tests\Fixtures\HotLabel;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The hot reload of `phemc watch` in debug mode (tests/Fixtures/app/src/Ui/Hot/HotPage.phem): the
 * page gets the URL of the stream, and a hot refresh renders the full page with its state.
 */
final class HotReloadTest extends TestCase
{
    use FixtureApp;

    /** @var resource|null the socket of a fake watcher */
    private $watcher;

    private string $file = __DIR__.'/../Fixtures/app/var/phem/hot.json';

    /** The fiber id of the content of the root element of the last open page. */
    private string $content = '';

    public function testThePageHasTheUrlOfTheStream(): void
    {
        $this->watch(id: 3);

        $value = $this->hotValue((string) $this->request('GET', '/hot')->getContent());

        self::assertNotNull($value);
        self::assertSame('http://127.0.0.1:1/'.str_repeat('ab', 16), $value['url']);
        self::assertSame('run1', $value['run']);
        self::assertSame(3, $value['id'], 'the id of the last message: a build after the render is not missed');
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', (string) $value['document']);
    }

    public function testNoWatcherGivesNoAttribute(): void
    {
        self::assertStringNotContainsString('data-phem-hot-value', (string) $this->request('GET', '/hot')->getContent(), 'no hot.json');

        $this->watch();
        self::assertNotNull($this->watcher);
        fclose($this->watcher);
        $this->watcher = null;

        self::assertStringNotContainsString('data-phem-hot-value', (string) $this->request('GET', '/hot')->getContent(), 'a hot.json of a watcher that stopped');
    }

    public function testTheHotReloadIsOnlyInDebugMode(): void
    {
        $this->watch();

        $kernel = $this->kernel = new TestKernel('nodebug', false);
        $kernel->boot();
        self::assertStringNotContainsString('data-phem-hot-value', (string) $this->request('GET', '/hot')->getContent());
        $kernel->shutdown();

        $this->kernel = new TestKernel('nohot', true);
        $this->kernel->boot();
        self::assertStringNotContainsString('data-phem-hot-value', (string) $this->request('GET', '/hot')->getContent(), '`hot_reload: false`');
    }

    public function testAStreamedPageHasTheAttributeInItsRootState(): void
    {
        $this->watch();

        $response = $this->fixtureKernel()->handle(Request::create('/head/stream'));
        self::assertInstanceOf(StreamedResponse::class, $response);
        $html = StreamedContent::of($response);

        self::assertSame(1, preg_match('/<template data-phem-root-state [^>]*data-phem-hot-value="([^"]+)"/', $html), 'with the state attributes, after the boundaries');
    }

    public function testTheDocumentHashIsTheSameForTheSameDocument(): void
    {
        $this->watch();

        $first = $this->hotValue((string) $this->request('GET', '/hot')->getContent());
        $again = $this->hotValue((string) $this->request('GET', '/hot')->getContent());
        self::assertSame($first['document'] ?? null, $again['document'] ?? null, 'the state attributes of the root element are not in the hash');

        HotLabel::$footer = 'footer v2';
        $changed = $this->hotValue((string) $this->request('GET', '/hot')->getContent());
        self::assertNotSame($first['document'] ?? null, $changed['document'] ?? null);
    }

    public function testAHotRefreshRendersTheFullPageWithItsState(): void
    {
        $this->watch();
        [$html, $state, $signature] = $this->open('/hot');
        $document = $this->hotValue($html)['document'] ?? null;

        // A change of the code of a component: its new HTML.
        HotLabel::$badge = 'v2';
        $hot = $this->json($this->refresh('/hot', $state, $signature, hot: true, document: $document));
        self::assertStringContainsString('<span id="hot-badge" data-phem-c="', $hot['streams']);
        self::assertStringContainsString('>v2</span>', $hot['streams']);
        self::assertStringContainsString('<button id="hot-count" data-phem-on-click="', $hot['streams'], 'with the state of the page');
        self::assertArrayNotHasKey('document', $hot, 'the document did not change');

        // A normal refresh does not render the document.
        HotLabel::$footer = 'footer v2';
        self::assertArrayNotHasKey('document', $this->json($this->refresh('/hot', $state, $signature, hot: false, document: $document)));

        // A change of the document: the answer has it, with the root element as a placeholder.
        $hot = $this->json($this->refresh('/hot', $state, $signature, hot: true, document: $document));
        self::assertStringContainsString('<footer id="hot-footer">footer v2</footer>', $hot['document']);
        self::assertStringContainsString('<phem-root></phem-root>', $hot['document']);
        self::assertStringNotContainsString('hot-count', $hot['document'], 'not the content of the root element');
        self::assertStringNotContainsString('<title data-phem-head', $hot['document'], 'the tags of {{ head() }} come from the templates');
        self::assertStringContainsString('<template data-phem-head="', $hot['document'], 'the <Head> templates of the document stay');
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $hot['documentHash']);
        self::assertNotSame($document, $hot['documentHash']);
        self::assertStringContainsString('<footer id="hot-footer">footer v1</footer>', $hot['previousDocument'], 'the document of the browser, from the render of the page');
        self::assertStringContainsString('<phem-root></phem-root>', $hot['previousDocument']);
        self::assertSame($hot['documentHash'], $this->hotValue((string) $this->request('GET', '/hot')->getContent())['document'] ?? null, 'the hash of the page and of the event are the same');
    }

    public function testAHotRefreshIsANormalRefreshWithoutDebugMode(): void
    {
        $this->kernel = new TestKernel('nohot', true);
        $this->kernel->boot();
        [, $state, $signature] = $this->open('/hot');

        HotLabel::$footer = 'footer v2';
        $data = $this->json($this->refresh('/hot', $state, $signature, hot: true, document: null));

        self::assertArrayHasKey('streams', $data);
        self::assertArrayNotHasKey('document', $data);
    }

    public function testAStateThatDoesNotFitTellsWhy(): void
    {
        [, $state] = $this->open('/hot');
        self::assertStringContainsString('"count":0', $state);
        [$forged, $signature] = $this->service('phem.state_codec', StateCodec::class)->encode(json_decode(str_replace('"count":0', '"count":"x"', $state), true, 512, \JSON_THROW_ON_ERROR), 'App\Ui\Hot\HotPage');

        $hot = $this->refresh('/hot', $forged, $signature, hot: true, document: null);
        self::assertSame(409, $hot->getStatusCode());
        $data = $this->json($hot);
        self::assertTrue($data['reload']);
        self::assertStringStartsWith('The state of <App\Ui\Hot\HotPage> that the browser sent does not fit the class: ', $data['reason']);

        self::assertSame('{"reload":true}', $this->refresh('/hot', $forged, $signature, hot: false, document: null)->getContent(), 'only a hot refresh tells why');
    }

    public function testThePayloadReadsAHotRefresh(): void
    {
        $hash = str_repeat('a1', 16);
        $payload = static fn (array $event): EventPayload => EventPayload::fromJson(json_encode(['state' => '{}', 'signature' => 's', 'handler' => null, 'event' => $event, 'bound' => []], \JSON_THROW_ON_ERROR));

        $hot = $payload(['type' => 'refresh', 'refresh' => true, 'hot' => true, 'document' => $hash]);
        self::assertTrue($hot->hot);
        self::assertSame($hash, $hot->document);

        self::assertFalse($payload(['type' => 'refresh', 'hot' => true])->hot, 'only a refresh');
        self::assertFalse($payload(['type' => 'refresh', 'refresh' => true, 'hot' => 1])->hot);
        self::assertNull($payload(['type' => 'refresh', 'refresh' => true, 'hot' => true, 'document' => 'x'])->document, 'a hash only');
    }

    public function testTheDocumentIgnoresTheRootElement(): void
    {
        $document = new HotDocument();
        $html = '<html><head><title data-phem-head="">A</title><template data-phem-head="0"><title>A</title></template></head><body><main TOKEN data-x="1"><p>One</p></main><footer>F</footer></body></html>';

        $one = $document->of($html, 'TOKEN');
        $two = $document->of(str_replace(['<p>One</p>', 'data-x="1"', '<title data-phem-head="">A</title>'], ['<p>Two</p>', 'data-phem-streaming', '<title data-phem-head="">B</title>'], $html), 'TOKEN');

        self::assertNotNull($one);
        self::assertSame($one, $two);
        self::assertStringContainsString('<body><phem-root></phem-root><footer>F</footer></body>', $one['html']);
        self::assertNull($document->of('<p>No root</p>', 'TOKEN'));
    }

    public function testTheDocumentsKeepTheNewestOnes(): void
    {
        $dir = sys_get_temp_dir().'/phem-hot-documents-'.bin2hex(random_bytes(4));
        $documents = new HotDocuments($dir);

        try {
            for ($i = 0; $i < 25; ++$i) {
                $documents->save(str_pad((string) $i, 32, '0', \STR_PAD_LEFT), "<p>$i</p>");
                touch($dir.'/'.str_pad((string) $i, 32, '0', \STR_PAD_LEFT).'.html', 1000 + $i);
            }

            $documents->save(str_pad('25', 32, '0', \STR_PAD_LEFT), '<p>25</p>');

            self::assertCount(20, glob($dir.'/*.html') ?: []);
            self::assertSame('<p>25</p>', $documents->find(str_pad('25', 32, '0', \STR_PAD_LEFT)));
            self::assertNull($documents->find(str_pad('0', 32, '0', \STR_PAD_LEFT)), 'the oldest one is gone');
            self::assertNull($documents->find('../../etc/passwd'), 'a hash only');
            self::assertNull($documents->find(null));
        } finally {
            exec('rm -rf '.escapeshellarg($dir));
        }
    }

    public function testTheBuildIsRefreshedOnlyAfterAMessageOfTheWatcher(): void
    {
        $dir = sys_get_temp_dir().'/phem-hot-opcache-'.bin2hex(random_bytes(4));
        mkdir($dir.'/build', 0o777, true);
        $opcache = new HotOpcache($dir, $dir.'/build', $dir.'/cache/opcache.stamp');

        try {
            self::assertFalse($opcache->refreshBuild(), 'no watcher');

            file_put_contents($dir.'/build/hot.json', '{"id":1}');
            self::assertTrue($opcache->refreshBuild());
            self::assertFalse($opcache->refreshBuild(), 'the same build');

            file_put_contents($dir.'/build/hot.json', '{"id":2}');
            self::assertTrue($opcache->refreshBuild(), 'the next build, also in the same second');
        } finally {
            exec('rm -rf '.escapeshellarg($dir));
        }
    }

    public function testAFileThatIsNotAWatcherFileGivesNoUrl(): void
    {
        $this->watch();
        $file = $this->file;

        foreach (['', '{', '[]', '{"url":"javascript:alert(1)","listen":"x","run":"r","id":1}', '{"url":"http://a/b","run":"r","id":1}'] as $json) {
            file_put_contents($file, $json);
            self::assertNull(new HotReloadUrl($file)->current(), $json);
        }
    }

    protected function tearDown(): void
    {
        HotLabel::reset();
        @unlink($this->file);

        if (null !== $this->watcher) {
            fclose($this->watcher);
            $this->watcher = null;
        }

        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * A fake watcher: a socket that listens, and its hot.json in the build dir.
     */
    private function watch(int $id = 1): void
    {
        $this->watcher = stream_socket_server('tcp://127.0.0.1:0') ?: null;
        self::assertNotNull($this->watcher);
        $listen = (string) stream_socket_get_name($this->watcher, false);

        file_put_contents($this->file, json_encode(['url' => 'http://127.0.0.1:1/'.str_repeat('ab', 16), 'listen' => $listen, 'run' => 'run1', 'id' => $id], \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{url: string, run: string, id: int, document: string|null}|null
     */
    private function hotValue(string $html): ?array
    {
        if (1 !== preg_match('/data-phem-hot-value="([^"]+)"/', $html, $m)) {
            return null;
        }

        return json_decode(html_entity_decode($m[1]), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{string, string, string} the HTML, the state and the signature of the page
     */
    private function open(string $uri): array
    {
        $html = (string) $this->request('GET', $uri)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/<phem-c data-phem-c="([^"]+)">/', $html, $content));
        $this->content = $content[1];

        return [$html, html_entity_decode($m[1]), $m[2]];
    }

    /**
     * A refresh as the phem controller sends it: the content of the root element is stale (see
     * markContentStale() in phem_controller.js).
     */
    private function refresh(string $uri, string $state, string $signature, bool $hot, ?string $document): Response
    {
        return $this->event($uri, ['state' => $state, 'signature' => $signature, 'handler' => null, 'event' => ['type' => 'refresh', 'refresh' => true, 'hot' => $hot, 'document' => $document], 'bound' => [], 'stale' => [$this->content]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
