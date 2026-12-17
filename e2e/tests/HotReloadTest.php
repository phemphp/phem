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

namespace App\Tests;

use App\HotProbe;

use function Playwright\Testing\expect;

/**
 * The hot reload of `phemc watch` (docs/hot-reload.md). The test runs a real watcher on a small
 * project in a temporary dir, and gives its hot.json to the app. A save in that project sends a
 * build message: the page renders again with its state, and with the label that HotProbe gives now.
 */
final class HotReloadTest extends E2eTestCase
{
    /** @var resource|null */
    private $watcher;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/phem-hot-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/src', 0o777, true);
        $this->save(1);

        $bin = getenv('PHEMC_BIN') ?: \dirname(__DIR__).'/vendor/bin/phemc';
        $this->watcher = proc_open([$bin, 'watch', 'src', '--out', 'out', '--no-warmup', '--no-xdebug', '--hot', '127.0.0.1:0'], [1 => ['file', $this->dir.'/watch.log', 'w'], 2 => ['file', $this->dir.'/watch.log', 'a']], $pipes, $this->dir) ?: null;
        self::assertNotNull($this->watcher);

        // The watcher writes hot.json after its first build.
        $file = $this->dir.'/out/hot.json';
        for ($i = 0; $i < 200 && !is_file($file); ++$i) {
            usleep(50_000);
        }

        self::assertFileExists($file, (string) @file_get_contents($this->dir.'/watch.log'));
        copy($file, $this->hotFile());
    }

    protected function tearDown(): void
    {
        if (null !== $this->watcher) {
            proc_terminate($this->watcher);
            proc_close($this->watcher);
            $this->watcher = null;
        }

        @unlink($this->hotFile());
        HotProbe::reset();
        exec('rm -rf '.escapeshellarg($this->dir));

        parent::tearDown();
    }

    public function testASaveRendersThePageAgainWithItsState(): void
    {
        $page = $this->visit('/hot');
        self::assertResponseIsSuccessful();
        $this->waitForControllers($page);
        // The EventSource of the hot reload.
        $this->waitForStream($page);

        $page->locator('#toggle')->click();
        // The bound value goes with the next event.
        $page->locator('#name')->fill('Ada');
        $page->locator('#increment')->click();
        expect($page->locator('#count'))->toHaveText('1');
        $page->evaluate('() => { window.hotMarker = true }');

        // A change of the code, then a save.
        HotProbe::set(HotProbe::LABEL, 'v2');
        $this->save(2);

        expect($page->locator('#label'))->toHaveText('v2');
        expect($page->locator('#footer'))->toHaveText('Footer v2');
        expect($page->locator('#name'))->toHaveValue('Ada');
        expect($page->locator('#count'))->toHaveText('1');
        self::assertTrue($page->evaluate('() => window.hotMarker === true'), 'the page did not load again');
    }

    public function testAChangeOfTheDocumentKeepsWhatScriptsAdded(): void
    {
        $page = $this->visit('/hot');
        $this->waitForControllers($page);
        $this->waitForStream($page);
        expect($page->locator('#footer'))->toHaveCSS('color', 'rgb(255, 0, 0)');

        // What scripts and the server add after the render: a modal route, the web debug toolbar
        // (its scripts too), and the lock of a modal.
        $page->evaluate(<<<'JS'
            () => {
                document.body.prepend(Object.assign(document.createElement('dialog'), { className: 'added-dialog' }))
                document.body.insertAdjacentHTML('beforeend', '<script>window.toolbar = 1</script><div class="sf-toolbar">Toolbar</div>')
                document.body.style.pointerEvents = 'none'
                window.hotMarker = true
            }
            JS);

        HotProbe::set(HotProbe::LABEL, 'v2');
        HotProbe::set(HotProbe::COLOR, 'rgb(0, 0, 255)');
        $this->save(2);

        expect($page->locator('#footer'))->toHaveText('Footer v2');
        expect($page->locator('#footer'))->toHaveCSS('color', 'rgb(0, 0, 255)');
        expect($page->locator('body > dialog.added-dialog:first-child'))->toHaveCount(1);
        expect($page->locator('body > .sf-toolbar'))->toHaveText('Toolbar');
        self::assertSame('none', $page->evaluate('() => document.body.style.pointerEvents'));
        self::assertSame(1, $page->evaluate('() => document.querySelectorAll(\'link[rel="stylesheet"][href^="data:text/css"]\').length'), 'the old stylesheet is gone');
        self::assertTrue($page->evaluate('() => window.hotMarker === true'), 'the page did not load again');
    }

    public function testAChangeOfTheJavaScriptLoadsThePageAgain(): void
    {
        $page = $this->visit('/hot');
        $this->waitForControllers($page);
        $this->waitForStream($page);
        $page->waitForFunction('() => window.hotScript === "1"');
        $page->evaluate('() => { window.hotMarker = true }');

        HotProbe::set(HotProbe::SCRIPT, '2');
        $this->save(2);

        $page->waitForFunction('() => window.hotScript === "2"');
        self::assertFalse($page->evaluate('() => window.hotMarker === true'), 'the page loaded again');
    }

    public function testAFailedBuildChangesNothing(): void
    {
        $page = $this->visit('/hot');
        $this->waitForControllers($page);
        $this->waitForStream($page);
        $page->evaluate(<<<'JS'
            () => {
                window.hotWarnings = []
                const warn = console.warn
                console.warn = (...args) => {
                    window.hotWarnings.push(args.join(' '))
                    warn(...args)
                }
            }
            JS);

        HotProbe::set(HotProbe::LABEL, 'v2');
        file_put_contents($this->dir.'/src/Probe.phem', "<?phem\nreturn <p>;\n");

        // The warning proves that the page got the message of the build.
        $page->waitForFunction('() => window.hotWarnings.some((w) => w.includes("the build failed"))');
        expect($page->locator('#label'))->toHaveText('v1');

        $this->save(3);
        expect($page->locator('#label'))->toHaveText('v2');
    }

    public function testTheTabsShareOneConnection(): void
    {
        $page = $this->visit('/hot');
        $this->waitForControllers($page);
        $this->waitForStream($page);

        // Another tab: a document of its own, with the same Web Locks and BroadcastChannel.
        $page->evaluate('() => document.body.append(Object.assign(document.createElement("iframe"), { src: "/hot" }))');
        $page->waitForFunction(<<<'JS'
            () => {
                const tab = document.querySelector('iframe')?.contentWindow
                const root = tab?.document.querySelector('[data-controller~="phem"]')

                return !!root && !!tab.Stimulus?.getControllerForElementAndIdentifier(root, 'phem')
            }
            JS);

        HotProbe::set(HotProbe::LABEL, 'v2');
        $this->save(2);

        expect($page->locator('#label'))->toHaveText('v2');
        $page->waitForFunction('() => document.querySelector("iframe").contentDocument.querySelector("#label")?.textContent === "v2"');
        self::assertSame(1, $page->evaluate('() => window.openStreams.size + document.querySelector("iframe").contentWindow.openStreams.size'), 'one EventSource for the two tabs');
    }

    private function hotFile(): string
    {
        return \dirname(__DIR__).'/var/phem/hot.json';
    }

    /**
     * A save of the source of the watched project.
     */
    private function save(int $version): void
    {
        file_put_contents($this->dir.'/src/Probe.phem', <<<PHEM
            <?phem

            namespace Hot;

            use Phem\\Attribute\\Component;
            use Phem\\Node;

            #[Component]
            function Probe(): Node
            {
                return <p>{$version}</p>;
            }

            PHEM);
    }
}
