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

use Phem\Command\WarmupCommand;
use Phem\EventListener\SourceMapListener;
use Phem\Manifest\Manifest;
use Phem\Manifest\SourceMap;
use Phem\State\PageState;
use Phem\State\StateCache;
use Phem\State\StateJson;
use Phem\Twig\TemplateWarmer;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Routing\RouterInterface;
use Symfony\UX\StimulusBundle\AssetMapper\ControllersMapGenerator;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Source;

final class AppTest extends TestCase
{
    use FixtureApp;

    private string $state;
    private string $signature;
    /** @var list<string> */
    private array $handlers;

    protected function setUp(): void
    {
        $html = (string) $this->request('GET', '/')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];
        preg_match_all('/data-phem-on-click="([^"]+)"/', $html, $h);
        $this->handlers = $h[1];
    }

    /** @return array{status: int, data: array<string, mixed>} */
    private function click(int $handler, ?string $state = null, string $uri = '/'): array
    {
        $response = $this->event($uri, [
            'state' => $state ?? $this->state,
            'signature' => $this->signature,
            'handler' => $this->handlers[$handler],
            'event' => ['type' => 'click'],
        ]);
        $data = json_decode((string) $response->getContent(), true);

        if (200 === $response->getStatusCode()) {
            $this->state = StateJson::apply($state ?? $this->state, $data['changes']);
            $this->signature = $data['signature'];
        }

        return ['status' => $response->getStatusCode(), 'data' => $data];
    }

    /** Loads a page, with its state and its click handlers for click(). */
    private function open(string $uri): string
    {
        $response = $this->request('GET', $uri);
        $html = (string) $response->getContent();
        self::assertSame(200, $response->getStatusCode(), $html);
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];
        preg_match_all('/data-phem-on-click="([^"]+)"/', $html, $h);
        $this->handlers = $h[1];

        return $html;
    }

    public function testPageRendersComponentsTemplatesAndSlots(): void
    {
        $response = $this->request('GET', '/');
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"en\">", $html);
        self::assertStringContainsString('<title data-phem-head="">Fixture Home</title>', $html, 'the page composes the document, and gives its title in a <Head>');
        self::assertStringContainsString('<body class="fixture"><div id="phem-root" data-controller="phem" data-action="click->phem#dispatch', html_entity_decode($html));
        self::assertStringNotContainsString('data-phem-page-value', $html, 'the page comes from the route of the event');
        self::assertSame(2, substr_count($html, 'Clicked 0 times'));
        self::assertStringContainsString('style="color: magenta; font-weight: 700">Apple', $html);
        self::assertStringContainsString('<ol id="mapped"><li data-phem-key="1">Cabbage</li><li data-phem-key="3">Apple</li></ol>', $html);
        self::assertStringContainsString('<p>Body 0</p>', $html, 'children slot sees the caller variables');
        self::assertStringContainsString('<footer><span class="badge badge-info">FOOT</span></footer>', $html, 'named slot');
        self::assertStringContainsString('Hits 0 times !', $html, 'class component with children');
        self::assertStringContainsString('<em id="no">No</em>', $html);
        self::assertStringNotContainsString('id="and"', $html);
        self::assertStringContainsString('<p class="theme-dark">Theme: dark</p>', $html, 'template component prop');
        self::assertStringContainsString('<p class="theme-light">Theme: light</p>', $html, 'template component default');
        self::assertMatchesRegularExpression('#<p class="greeting" data-phem-c="phem[0-9a-f]{12}">Hello, ADA!</p>#', $html, 'function component: the fiber id is on its root element');
        self::assertStringContainsString('<span class="tag">untagged</span>', $html, 'slot default without children');
        self::assertStringContainsString('<span class="tag">urgent</span>', $html, 'slot default with children');
        self::assertStringContainsString('<span id="items">item1</span>', $html, 'mount() sets the first state');
        self::assertCount(5, $this->handlers);
    }

    public function testLiftedStateUpdatesBothButtons(): void
    {
        $r = $this->click(0);
        self::assertSame(200, $r['status']);
        self::assertSame(2, substr_count($r['data']['streams'], 'Clicked 1 times'));
        self::assertStringNotContainsString('<title data-phem-head', $r['data']['streams']);

        $r = $this->click(1);
        self::assertSame(2, substr_count($r['data']['streams'], 'Clicked 2 times'));
    }

    public function testRestPropsSpreadOnAnElement(): void
    {
        $html = (string) $this->request('GET', '/rest')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];
        preg_match_all('/data-phem-on-(?:click|dblclick)="([^"]+)"/', $html, $h);
        $this->handlers = $h[1];

        self::assertMatchesRegularExpression('#<button type="submit" data-phem-on-click="[^"]+" id="a" data-role="counter" aria-label="Count">Clicked 0 times</button>#', $html, 'a template component; the spread replaces type');
        self::assertMatchesRegularExpression('#<button class="override" data-phem-on-dblclick="[^"]+" data-phem-c="phem[0-9a-f]{12}">HI</button>#', $html, 'a function component; the spread replaces className');
        self::assertStringContainsString('<button type="button" id="forwarded">Clicked 7 times</button>', $html, 'rest props forwarded to a component');
        self::assertStringContainsString('<button type="button">Clicked 0 times</button>', $html, 'no rest props');
        self::assertMatchesRegularExpression('#<a class="primary" href="/" data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]{12}">Home 0</a>#', $html, 'a class component; the rest prop replaces className');
        self::assertMatchesRegularExpression('#<a class="link" data-phem-c="phem[0-9a-f]{12}">Plain</a>#', $html, 'a class component without rest props');
        self::assertStringContainsString('<button class="btn btn-md wide">Merged</button>', $html, 'a ClassList merges with the class of the caller');
        self::assertStringContainsString('<button class="btn btn-md btn-primary big zero">Merged</button>', $html, 'a wrapper keeps its classes');
        self::assertStringContainsString('<p class="note note-0">Note</p>', $html, 'a quoted class with an expression');
        self::assertCount(3, $this->handlers);

        $r = $this->click(0, uri: '/rest');
        self::assertSame(200, $r['status']);
        self::assertSame(2, substr_count($r['data']['streams'], 'Clicked 1 times'), 'onClick in the rest props');

        $r = $this->click(1, uri: '/rest');
        self::assertSame(2, substr_count($r['data']['streams'], 'Clicked 2 times'), 'onDoubleClick in the rest props');

        $r = $this->click(2, uri: '/rest');
        self::assertStringContainsString('Home 3', $r['data']['streams'], 'onClick in the rest prop of a class component');
    }

    public function testDynamicElementTakesItsTagFromAValue(): void
    {
        $html = (string) $this->request('GET', '/dynamic')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];
        preg_match_all('/data-phem-on-click="([^"]+)"/', $html, $h);
        $this->handlers = $h[1];

        self::assertStringContainsString('<button class="btn" type="button">Save</button>', $html, 'the default tag');
        self::assertStringContainsString('<a class="btn wide" href="/docs">Docs</a>', $html, 'the tag of the caller, and the classes merge');
        self::assertStringContainsString('<img src="/a.png">', $html, 'a void element has no end tag');
        self::assertStringNotContainsString('</img>', $html);
        self::assertMatchesRegularExpression('#<article id="counter" data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]{12}">Count 0</article>#', $html, 'the id of the component goes on the element');
        self::assertStringContainsString('<ul><li data-phem-key="1">1</li><li data-phem-key="2">2</li></ul>', $html, 'a key');
        self::assertCount(2, $this->handlers);

        $r = $this->click(0, uri: '/dynamic');
        self::assertSame(200, $r['status']);
        self::assertMatchesRegularExpression('#<article id="counter" data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]{12}">Count 1</article>#', $r['data']['streams'], 'a handler on the element');
    }

    public function testSlotsListsTitlesAndReadonlyProps(): void
    {
        $html = (string) $this->request('GET', '/edge')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        $this->state = html_entity_decode($m[1]);
        $this->signature = $m[2];
        preg_match_all('/data-phem-on-click="([^"]+)"/', $html, $h);
        $this->handlers = $h[1];

        self::assertStringContainsString('<title data-phem-head="">Fixture</title>', $html, 'the <title> of an SVG is not the title of the page');
        self::assertStringContainsString('<svg id="icon"><title>Icon</title></svg>', $html);
        self::assertStringContainsString('<p id="body">Body</p>', $html, 'a required slot of a template component');
        self::assertStringContainsString('<footer>Foot 0</footer>', $html, 'the template tests a given slot');
        self::assertStringContainsString('<footer><em>No prop</em></footer>', $html, 'a slot prop with markup');
        self::assertSame(2, substr_count($html, '<footer>'), 'no footer without the slot, and no footer for an empty slot');
        self::assertStringContainsString('<ul id="odd"><li data-phem-key="1">1</li><li data-phem-key="3">3</li></ul>', $html, 'a list of markup with null items');
        self::assertMatchesRegularExpression('#<span id="label" data-phem-c="phem[0-9a-f]{12}">n=0</span>#', $html);
        self::assertMatchesRegularExpression('#<h3 id="heading" data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]{12}">Edge 0</h3>#', $html, 'the members of a parent class outside the sources');
        self::assertStringContainsString('<p id="path">/edge</p>', $html, 'the app global of Twig');

        $r = $this->click(0, uri: '/edge');
        self::assertSame(200, $r['status']);
        self::assertMatchesRegularExpression('#<span id="label" data-phem-c="phem[0-9a-f]{12}">n=1</span>#', $r['data']['streams'], 'a readonly prop gets the new value of the second pass');
        self::assertStringContainsString('<footer>Foot 1</footer>', $r['data']['streams']);
        self::assertStringContainsString('<footer><em>Prop 1</em></footer>', $r['data']['streams'], 'a slot prop renders again with its owner');

        $r = $this->click(1, uri: '/edge');
        self::assertStringContainsString('Edge 1</h3>', $r['data']['streams'], 'a handler of the parent class');
    }

    public function testAReadonlySlotKeepsTheFiberOrder(): void
    {
        $html = $this->open('/edge/readonly-slot');
        self::assertMatchesRegularExpression('#<div id="shelf" data-phem-c="phem[0-9a-f]+"><button data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]+">own 0</button><button data-phem-on-click="[^"]+" data-phem-c="phem[0-9a-f]+">slot 0</button></div>#', $html);

        $r = $this->click(0, uri: '/edge/readonly-slot');
        self::assertSame(200, $r['status']);
        self::assertStringContainsString('own 1', $r['data']['streams'], 'the click goes to the chip of the shelf');
        self::assertStringNotContainsString('slot 1', $r['data']['streams']);
    }

    public function testANewInstanceForAReadonlyPropIsMounted(): void
    {
        self::assertMatchesRegularExpression('#<span id="gauge" data-phem-c="phem[0-9a-f]{12}">n0</span>#', $this->open('/edge/mount'));

        $r = $this->click(0, uri: '/edge/mount');
        self::assertSame(200, $r['status']);
        self::assertMatchesRegularExpression('#<span id="gauge" data-phem-c="phem[0-9a-f]{12}">n1</span>#', $r['data']['streams']);
    }

    public function testTheSlotsOfAParentClassOutsideTheSources(): void
    {
        self::assertMatchesRegularExpression('#<div id="boxed" data-phem-c="phem[0-9a-f]{12}"><b>kid</b>\|f</div>#', $this->open('/edge/open-slots'));
    }

    public function testASlotThatATemplateTestsRendersOnce(): void
    {
        $html = $this->open('/edge/if-slot');
        self::assertSame(1, substr_count($html, 'foot 0'));

        preg_match_all('/ data-phem-c="(phem[0-9a-f]+)"/', $html, $ids);
        $state = json_decode($this->state, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($state);
        self::assertSame([], array_values(array_diff(array_keys(PageState::fromArray($state)->fibers), $ids[1])), 'each fiber of the state is in the page');
    }

    public function testAListWithNullItemsIsAnArrayProp(): void
    {
        self::assertMatchesRegularExpression('#<p id="count" data-phem-c="phem[0-9a-f]{12}">2</p>#', $this->open('/edge/list-prop'));
    }

    public function testClassComponentUsesItsInjectedService(): void
    {
        for ($i = 1; $i <= 3; ++$i) {
            $r = $this->click(2);
        }

        self::assertSame(1, substr_count($r['data']['streams'], '<turbo-stream'));
        self::assertStringContainsString('Hits 3 times', $r['data']['streams']);

        // Limits::$max is 3: nothing changed, so no stream.
        $r = $this->click(2);
        self::assertSame('', $r['data']['streams']);
        self::assertStringContainsString('"count":3', $this->state);
    }

    public function testToggleAndMountRunsOnlyWithoutState(): void
    {
        $r = $this->click(3);
        self::assertStringContainsString('<strong id="yes">Yes</strong>', $r['data']['streams']);
        self::assertStringContainsString('<span id="and">and-shown</span>', $r['data']['streams']);
        self::assertStringContainsString('ON', $r['data']['streams']);

        $this->click(4);
        $r = $this->click(4);
        self::assertStringContainsString('<span id="items">item1,item2,item3</span>', $r['data']['streams']);
    }

    /** A state under phem.state_cache_min_size goes with each event: the cache does not keep it. */
    public function testCacheDoesNotKeepASmallState(): void
    {
        $cache = $this->service('phem.state_cache', StateCache::class);
        self::assertLessThan(4096, \strlen($this->state));
        self::assertNull($cache->find($this->signature), 'the page render');

        self::assertSame(200, $this->click(0)['status']);
        self::assertNull($cache->find($this->signature), 'the event');
    }

    /** The phem controller reads the answer with JSON.parse() only: no HEX escapes make it larger. */
    public function testEventAnswerHasNoHexEscapes(): void
    {
        $response = $this->event('/', [
            'state' => $this->state,
            'signature' => $this->signature,
            'handler' => $this->handlers[0],
            'event' => ['type' => 'click'],
        ]);
        $json = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        // The entry of the counter, or a patch of it: both start with the text of its first property.
        self::assertStringContainsString('"{\\"count\\":1', $json, 'a quote of the state is \\"');
        self::assertStringContainsString('<turbo-stream action=\\"replace\\"', $json, 'the streams keep their < and their slashes');
        self::assertStringNotContainsString('\\u00', $json);
        self::assertSame('nosniff', $this->event('/', ['handler' => 'h', 'signature' => '1.'.str_repeat('a', 64)])->headers->get('X-Content-Type-Options'), 'also a reload');
    }

    public function testForgedStateIsRejected(): void
    {
        $r = $this->click(0, str_replace('"count":0', '"count":99', $this->state));
        self::assertSame(409, $r['status']);
        self::assertTrue($r['data']['reload']);
    }

    public function testStateIsSignedForItsPage(): void
    {
        $r = $this->click(0, uri: '/about');
        self::assertSame(409, $r['status']);
        self::assertTrue($r['data']['reload']);
    }

    public function testBadEventAndUnknownRoute(): void
    {
        self::assertSame(400, $this->event('/', '{}')->getStatusCode());
        self::assertSame(404, $this->event('/_phem/event', '{}')->getStatusCode(), 'no shared event route');
        self::assertSame(405, $this->request('POST', '/')->getStatusCode(), 'the methods of the #[Route], without the event header');
        self::assertSame(404, $this->request('GET', '/nope')->getStatusCode());
    }

    public function testClassNamesInMarkupReadCasesAndLinkToPages(): void
    {
        $html = (string) $this->request('GET', '/links')->getContent();

        self::assertStringContainsString('<p id="size">large</p>', $html, 'a case of an enum');
        self::assertStringContainsString('<li data-phem-key="s">Small</li><li data-phem-key="l">Large</li>', $html, 'the cases of an enum');
        self::assertStringContainsString('<a id="about" href="/about">', $html, 'a function page');
        self::assertStringContainsString('<a id="marie" href="/scientists/2?tab=s">', $html, 'an entity prop gives its id');
        self::assertStringContainsString('<a id="self" href="http://localhost/links?size=s">', $html, 'an absolute URL');
    }

    public function testRouteAttributesExposeThePages(): void
    {
        $router = $this->service('router', RouterInterface::class);

        self::assertSame('/', $router->generate('home'), 'the name of the #[Route]');
        self::assertSame('/about', $router->generate('app_ui_about_aboutpage'), 'the default name');
        self::assertSame('/about-us', $router->generate('about_us'), 'a repeated #[Route]');

        foreach (['/about', '/about-us'] as $path) {
            $response = $this->request('GET', $path);
            self::assertSame(200, $response->getStatusCode());
            self::assertMatchesRegularExpression('#<p id="about" data-phem-c="phem[0-9a-f]{12}">About</p>#', (string) $response->getContent(), 'a function page');
        }
    }

    public function testAFunctionPageRendersComponentsWithState(): void
    {
        $html = $this->open('/welcome');

        self::assertStringContainsString('<title data-phem-head="">Welcome</title>', $html);
        self::assertStringContainsString('<p id="welcome">Welcome, Ada!</p>', $html, 'the PHP code of the function');
        self::assertStringContainsString('data-count="0"', $html);

        $r = $this->click(0, uri: '/welcome');

        self::assertSame(200, $r['status'], json_encode($r['data'], \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"count":1', $this->state, 'the event of the page URL runs the handler of the component');
    }

    public function testAHandlerGetsTheArgumentsOfAController(): void
    {
        $this->open('/arguments');

        $r = $this->click(0, uri: '/arguments');
        self::assertSame(200, $r['status'], json_encode($r['data'], \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('<p id="log">/arguments click</p>', $r['data']['streams'], 'a service, then the event');

        $r = $this->click(1, uri: '/arguments');
        self::assertSame(200, $r['status'], json_encode($r['data'], \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('<p id="log">POST - test</p>', $r['data']['streams'], 'the request and #[Autowire], with no event');

        $r = $this->click(2, uri: '/arguments');
        self::assertSame(200, $r['status'], json_encode($r['data'], \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('<p id="log">closure click /arguments</p>', $r['data']['streams'], 'a closure of render()');
    }

    public function testAPageChoosesItsDocument(): void
    {
        $html = html_entity_decode((string) $this->request('GET', '/document')->getContent());

        self::assertStringContainsString('<html lang="es">', $html, 'another document component');
        self::assertStringContainsString('<title data-phem-head="">Documento 3</title>', $html, 'the <Head> of the page, with its state');
        self::assertMatchesRegularExpression('#<body>\s*<main id="phem-root" data-controller="phem extra" data-action="click->phem\#dispatch [^"]*" data-phem-state-value="\{\n"_tree":"[^"]*",(?:\n"phem[0-9a-f]+":\{[^}]*\},?){2}\n\}" data-phem-signature-value="[^"]*" data-phem-state-inline-value="4096" class="custom page"><phem-c data-phem-c="phem[0-9a-f]+">\s*<template data-phem-head="\d+"><title>Documento 3</title></template>\s*<p id="document">Document</p>\s*</phem-c></main>\s*<footer id="doc-footer">#', $html);
        // The ids of the states come from the names of the components, so their order can change.
        self::assertMatchesRegularExpression('#\n"phem[0-9a-f]+":\{"count":3\}#', $html);
        self::assertMatchesRegularExpression('#\n"phem[0-9a-f]+":\{"on":false\}#', $html);

        $html = (string) $this->request('GET', '/about')->getContent();
        self::assertStringContainsString('<title data-phem-head="">Fixture</title>', $html, 'a page with the title of the document');
        self::assertStringContainsString('<body class="fixture">', $html);
    }

    public function testAssetMapperHasTheClient(): void
    {
        $assets = $this->service('asset_mapper', AssetMapperInterface::class);

        $controller = $assets->getAsset('phemjs/phem_controller.js');
        self::assertNotNull($controller);
        self::assertStringEndsWith('/assets/dist/phem_controller.js', $controller->sourcePath);
        self::assertNotNull($assets->getAsset('phemjs/phem.css'));

        // Each page loads the controller: two files. The other ones load when the page needs them.
        $imports = [];
        foreach ($controller->getJavaScriptImports() as $import) {
            if ($import->addImplicitlyToImportMap) {
                $imports[$import->assetLogicalPath] = $import->isLazy;
            }
        }

        ksort($imports);
        self::assertSame([
            'phemjs/phem_hot.js' => true,
            'phemjs/phem_modal_route.js' => true,
            'phemjs/phem_offline_queue.js' => true,
            'phemjs/phem_shared.js' => false,
            'phemjs/phem_stream_targets.js' => true,
            'phemjs/phem_upload.js' => true,
        ], $imports);

        $map = $this->service('stimulus.asset_mapper.controllers_map_generator', ControllersMapGenerator::class)->getControllersMap();
        self::assertArrayHasKey('phem', $map, 'the name of the controller in assets/package.json');
        self::assertSame($controller->sourcePath, $map['phem']->asset->sourcePath);
        self::assertFalse($map['phem']->isLazy);
        self::assertStringEndsWith('/assets/dist/phem.css', $map['phem']->autoImports[0]->path);
    }

    public function testComponentInAPlainTwigTemplate(): void
    {
        $twig = $this->service('twig', Environment::class);
        $html = $twig->createTemplate("{% phem_component 'App\\\\Ui\\\\Greeting' with {name: 'twig'} %}")->render();

        self::assertMatchesRegularExpression('#^<p class="greeting" data-phem-c="phem[0-9a-f]+">Hello, TWIG!</p>$#', $html);
    }

    public function testAFunctionWithoutTheComponentAttributeIsAPlainFunction(): void
    {
        /** @var Manifest $manifest */
        $manifest = $this->fixtureKernel()->getContainer()->get('phem.manifest');

        self::assertNotNull($manifest->component('App\\Ui\\Greeting'));
        self::assertNull($manifest->component('App\\Ui\\Shout'), 'no #[Component]');
        self::assertTrue(\function_exists('App\\Ui\\Shout'), 'the compiled file declares the function');
    }

    public function testTwigErrorsPointToThePhemSource(): void
    {
        /** @var Manifest $manifest */
        $manifest = $this->fixtureKernel()->getContainer()->get('phem.manifest');
        $projectDir = $this->fixtureKernel()->getProjectDir();
        $error = new \RuntimeException('outer', 0, new RuntimeError('Boom.', 3, new Source('', '@phemc/Ui/HomePage.6.twig')));

        (new SourceMapListener(new SourceMap($manifest, $projectDir)))->map($error);

        $twigError = $error->getPrevious();
        self::assertInstanceOf(RuntimeError::class, $twigError);
        self::assertNotNull($twigError->getSourceContext());
        self::assertSame('src/Ui/HomePage.phem', $twigError->getSourceContext()->getName());
        self::assertSame($projectDir.'/src/Ui/HomePage.phem', $twigError->getFile());
        $templateLine = (require $manifest->file())['templates']['Ui/HomePage.6.twig']['line'];
        self::assertSame($templateLine + 2, $twigError->getLine(), 'line 3 of the template');
    }

    public function testWarmupCommandDumpsTheRouterCache(): void
    {
        $kernel = $this->fixtureKernel();
        $file = $kernel->getCacheDir().'/url_generating_routes.php';
        @unlink($file);

        $tester = new CommandTester((new Application($kernel))->find('phem:warmup'));

        self::assertSame(0, $tester->execute([], ['capture_stderr_separately' => true]));
        self::assertMatchesRegularExpression('/^phem: compiled \d+ template\(s\) into the Twig cache in \d+ ms\nphem: dumped the router cache in \d+ ms\n$/', $tester->getErrorOutput());
        self::assertFileExists($file);

        $routes = require $file;
        self::assertArrayHasKey('about_us', $routes);
        self::assertArrayHasKey('welcome', $routes);
    }

    public function testWarmupCommandSaysWhenTheRouterCannotDumpItsCache(): void
    {
        $warmer = $this->service('phem.twig.template_warmer', TemplateWarmer::class);
        $command = new WarmupCommand($warmer, self::createStub(RouterInterface::class), sys_get_temp_dir());
        $output = new BufferedOutput();

        self::assertSame(0, $command($output));
        self::assertStringContainsString('cannot dump its cache: the editors show only the routes of the pages and of the controllers', $output->fetch());
    }

    public function testRenderCommandPrintsAPage(): void
    {
        $tester = new CommandTester((new Application($this->fixtureKernel()))->find('phem:render'));

        self::assertSame(0, $tester->execute(['path' => '/']));
        self::assertStringStartsWith('<!DOCTYPE html>', $tester->getDisplay());
        self::assertStringContainsString('<title data-phem-head="">Fixture Home</title>', $tester->getDisplay());
    }
}
