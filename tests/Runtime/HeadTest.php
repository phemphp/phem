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

use Phem\Http\PageRenderer;
use Phem\Rendering\Renderer;
use Phem\Test\Internal\StreamedContent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The `<Head>` tags of the pages (app/src/Ui/Head/HeadPage.phem, see Phem\Rendering\HeadTags).
 */
final class HeadTest extends TestCase
{
    use FixtureApp;

    public function testTheTagsOfThePageReplaceTheTagsOfTheDocument(): void
    {
        $html = (string) $this->request('GET', '/head')->getContent();

        self::assertSame(1, preg_match('#<head>(.*?)</head>#s', $html, $head));
        self::assertStringContainsString('<title data-phem-head="">(3) Inbox</title><meta name="description" content="3 unread messages of Tom &amp; Jerry" data-phem-head=""><meta property="og:title" content="Inbox" data-phem-head=""><link rel="canonical" href="/head" data-phem-head="">', $head[1], 'the first tag of a key gives its place, and the attributes are escaped');
        self::assertStringContainsString('<template data-phem-head="4"><title>Fixture</title><meta name="description" content="The fixture app"></template>', $head[1], 'the <Head> of the document');
        self::assertSame(1, preg_match('#<body[^>]*>(.*)</body>#s', $html, $body));
        self::assertStringContainsString('<template data-phem-head="8"><title>(3) Inbox</title><meta name="description" content="3 unread messages of Tom &amp; Jerry"><meta property="og:title" content="Inbox"><link rel="canonical" href="/head"></template>', $body[1], 'the template of the <Head> stays where it stands');
    }

    public function testTheTitleIsText(): void
    {
        $html = (string) $this->request('GET', '/document/escaped')->getContent();

        self::assertStringContainsString('<title data-phem-head="">Tom &amp; Jerry &lt;script&gt; 0</title>', $html);
        self::assertStringContainsString('<template data-phem-head="8"><title>Tom &amp; Jerry &lt;script&gt; 0</title></template>', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testAHeadOfAComponentIsDeeperThanThePage(): void
    {
        $html = (string) $this->request('GET', '/head/nested')->getContent();

        self::assertStringContainsString('<title data-phem-head="">Hello</title>', $html, 'the reader wins over the page, before it in the page');
        self::assertStringContainsString('<meta property="og:title" content="Inbox" data-phem-head="">', $html, 'the other tags of the page stay');
        self::assertStringContainsString('<template data-phem-head="10"><title>Hello</title></template>', $html);
    }

    public function testTheTitleOfThePageWinsOverItsLayout(): void
    {
        $html = (string) $this->request('GET', '/head/layout')->getContent();

        self::assertStringContainsString('<title data-phem-head="">Page in a layout</title>', $html, 'the content of a slot is deeper than the layout');
        self::assertSame(1, substr_count($html, '<title data-phem-head'));
    }

    public function testTheTagsOfAFailedSubtreeGoAway(): void
    {
        $html = (string) $this->request('GET', '/head/boundary')->getContent();

        self::assertStringContainsString('<title data-phem-head="">Reports</title>', $html);
        self::assertStringContainsString('id="report-error"', $html);
        self::assertStringNotContainsString('Broken report', $html);
    }

    public function testAnEventSendsTheTemplatesWithTheMorph(): void
    {
        $html = (string) $this->request('GET', '/head')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/id="read" type="button" data-phem-on-click="([^"]+)"/', $html, $h));

        $data = json_decode((string) $this->event('/head', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $h[1], 'event' => ['type' => 'click']])->getContent(), true);

        self::assertStringContainsString('<template data-phem-head="8"><title>(2) Inbox</title><meta name="description" content="2 unread messages of Tom &amp; Jerry">', $data['streams']);
        self::assertArrayNotHasKey('head', $data);
    }

    public function testAnEventThatRemovesAComponentRemovesItsTemplate(): void
    {
        $html = (string) $this->request('GET', '/head/nested')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));
        self::assertSame(1, preg_match('/id="close" type="button" data-phem-on-click="([^"]+)"/', $html, $h));

        $data = json_decode((string) $this->event('/head/nested', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => $h[1], 'event' => ['type' => 'click']])->getContent(), true);

        self::assertStringContainsString('<template data-phem-head="8"><title>Inbox</title>', $data['streams']);
        self::assertStringNotContainsString('Hello', $data['streams']);
    }

    public function testAStreamedBoundarySendsItsTemplate(): void
    {
        $response = $this->fixtureKernel()->handle(Request::create('/head/stream'));
        self::assertInstanceOf(StreamedResponse::class, $response);

        $html = StreamedContent::of($response);
        $shell = substr($html, 0, (int) strpos($html, '<template data-phem-for'));
        self::assertStringContainsString('<title data-phem-head="">Loading the report</title>', $shell, 'the title of the page, before the boundary');
        self::assertStringContainsString('Loading…', $shell);
        self::assertSame(1, preg_match('#<template data-phem-for="phem\w+"><p id="report" data-phem-c="phem\w+">\s*<template data-phem-head="\d+"><title>Report ready</title></template>#', $html), 'the template is in the chunk of the boundary');
    }

    public function testTheTitleOfTheDocumentIsTheDefaultTitle(): void
    {
        $html = (string) $this->request('GET', '/head/default')->getContent();

        self::assertSame(1, preg_match('#<head>(.*?)</head>#s', $html, $head));
        self::assertStringContainsString('<template data-phem-head="4"><title>Default</title></template>', $head[1], 'an implicit <Head>');
        self::assertStringContainsString('<title data-phem-head="">Default</title>', $head[1]);
        self::assertSame(1, substr_count($html, '<title data-phem-head'), 'the title of the page, once');
    }

    public function testTheHeadOfThePageReplacesTheTitleOfTheDocument(): void
    {
        $html = (string) $this->request('GET', '/head/default/replaced')->getContent();

        self::assertSame(1, preg_match('#<head>(.*?)</head>#s', $html, $head));
        self::assertStringContainsString('<title data-phem-head="">Replaced</title>', $head[1]);
        self::assertStringNotContainsString('<title data-phem-head="">Default</title>', $head[1]);
        self::assertStringContainsString('<title>Default</title></template>', $head[1], 'the default stays in its template, for the client');
    }

    public function testThePageNeedsTheHeadFunctionInItsDocument(): void
    {
        $pages = $this->service('phem.page_renderer', PageRenderer::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "App\Ui\Head\MissingHeadPage" has <Head> tags, but its document does not print them: add `{{ head() }}` in the <head> of the document.');

        $pages->response('App\Ui\Head\MissingHeadPage', Request::create('/head/missing'));
    }

    public function testAPushHasItsTemplate(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        $html = $renderer->detached(\App\Ui\Head\PushedTitle());

        self::assertMatchesRegularExpression('#^<p><template data-phem-head="\d+"><title>Pushed</title></template>New message</p>$#', $html);
    }

    public function testAPushCanHaveTheWordsOfAMarkerInItsText(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        // The text and the values of a user: only an attribute name is a marker of the page.
        $html = '<p title="see data-phem-bind=x">see data-phem-bind for the details</p>';

        self::assertSame($html, $renderer->detached(new \Phem\Html($html)));
    }

    public function testAPushCannotHaveAHandlerOfThePage(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        $this->expectException(\LogicException::class);

        $renderer->detached(new \Phem\Html('<button data-phem-on-click="phem1.save">Save</button>'));
    }

    public function testAPushCannotHideAHandlerOfThePageAfterAQuotedGreaterThanSign(): void
    {
        $renderer = $this->service('phem.renderer', Renderer::class);

        $this->expectException(\LogicException::class);

        $renderer->detached(new \Phem\Html('<a title="a>b" data-phem-on-click="phem1.save">x</a>'));
    }
}
