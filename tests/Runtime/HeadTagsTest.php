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

use Phem\Rendering\HeadTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeadTagsTest extends TestCase
{
    public function testATemplateHasTheDepthAndTheTags(): void
    {
        self::assertSame('<template data-phem-head="7"><title>Home</title><meta name="description" content="Tom &amp; Jerry"></template>', HeadTags::template(7, "\n    <title>Home</title>\n    <meta name=\"description\" content=\"Tom &amp; Jerry\" />\n"));
    }

    public function testATemplateWithNoTagsIsEmpty(): void
    {
        self::assertSame('', HeadTags::template(7, "\n  "));
    }

    public function testTheTextOfATitleIsEscaped(): void
    {
        self::assertSame('<template data-phem-head="3"><title>a &lt;/template&gt; &amp; b</title></template>', HeadTags::template(3, '<title>a &lt;/template&gt; &amp; b</title>'));
    }

    public function testAValueCannotCloseTheTemplate(): void
    {
        $value = '</template><template data-phem-head="99"><script>alert(1)</script></template>';
        $template = HeadTags::template(3, '<meta name="description" content="'.htmlspecialchars($value).'">');

        self::assertSame('<template data-phem-head="3"><meta name="description" content="&lt;/template&gt;&lt;template data-phem-head=&quot;99&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;/template&gt;"></template>', $template);

        $tags = new HeadTags();
        $html = $tags->fill('<head>'.$tags->token().'</head><body>'.$template.'</body>', 'App\Page');

        self::assertStringNotContainsString('<script', $html);
        self::assertStringStartsWith('<head><meta name="description" content="&lt;/template&gt;', $html);
        self::assertSame(1, substr_count($html, 'data-phem-head=""'), 'one tag in the <head>');
    }

    public function testFillChecksTheTagsOfThePage(): void
    {
        $tags = new HeadTags();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A <Head> has the <script> element');

        $tags->fill('<head>'.$tags->token().'</head><template data-phem-head="3"><script>alert(1)</script></template>', 'App\Page');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notAllowed(): iterable
    {
        yield 'an element of the body' => ['<div>Home</div>', 'A <Head> has the <div> element, but it can have only <title>, <meta> and <link> tags.'];
        yield 'a script' => ['<script>alert(1)</script>', 'A <Head> has the <script> element'];
        yield 'a style' => ['<title>Home</title><style>p{}</style>', 'A <Head> has the <style> element'];
        yield 'a template' => ['<template data-phem-head="3"><title>Home</title></template>', 'A <Head> has the <template> element'];
        yield 'text' => ['Home', 'A <Head> has the text "Home"'];
    }

    #[DataProvider('notAllowed')]
    public function testAHeadHasOnlyTitleMetaAndLinkTags(string $html, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        HeadTags::template(3, $html);
    }

    public function testTheDeepestTitleWins(): void
    {
        $tags = new HeadTags();
        $html = '<head>'.$tags->token().'</head>'.HeadTags::template(7, '<title>Page</title>').HeadTags::template(4, '<title>Document</title>');

        self::assertStringStartsWith('<head><title data-phem-head="">Page</title></head>', $tags->fill($html, 'App\Page'));
    }

    public function testWithTheSameDepthTheLastTitleWins(): void
    {
        $tags = new HeadTags();
        $html = $tags->token().HeadTags::template(7, '<title>First</title>').HeadTags::template(7, '<title>Second</title>');

        self::assertStringStartsWith('<title data-phem-head="">Second</title><template', $tags->fill($html));
    }

    public function testMetaTagsAreDuplicatesByTheirKey(): void
    {
        $tags = new HeadTags();
        $html = $tags->token()
            .HeadTags::template(4, '<meta charset="utf-8"><meta name="Description" content="Doc"><meta property="og:title" content="Doc"><meta http-equiv="refresh" content="30"><meta name="robots" content="all">')
            .HeadTags::template(7, '<meta charset="latin1"><meta name="description" content="Page"><meta property="og:title" content="Page"><meta http-equiv="Refresh" content="60">');

        self::assertStringStartsWith('<meta charset="latin1" data-phem-head=""><meta name="description" content="Page" data-phem-head=""><meta property="og:title" content="Page" data-phem-head=""><meta http-equiv="Refresh" content="60" data-phem-head=""><meta name="robots" content="all" data-phem-head=""><template', $tags->fill($html), 'in the order of the first tag of each key');
    }

    public function testTheLinkTagsStayOnceEach(): void
    {
        $tags = new HeadTags();
        $html = $tags->token().HeadTags::template(4, '<link rel="icon" href="/a.png"><title>Doc</title>').HeadTags::template(7, '<link rel="icon" href="/b.png"><link rel="icon" href="/a.png">');

        self::assertStringStartsWith('<title data-phem-head="">Doc</title><link rel="icon" href="/a.png" data-phem-head=""><link rel="icon" href="/b.png" data-phem-head=""><template', $tags->fill($html), 'the links after the keyed tags');
    }

    public function testAPageWithTagsPrintsThem(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page "App\Page" has <Head> tags, but its document does not print them: add `{{ head() }}` in the <head> of the document.');

        new HeadTags()->fill('<head></head>'.HeadTags::template(7, '<title>Home</title>'), 'App\Page');
    }

    public function testFillWithNoTokenKeepsTheHtml(): void
    {
        self::assertSame('<head></head>', new HeadTags()->fill('<head></head>', 'App\Page'));

        $html = '<p>'.HeadTags::template(2, '<title>Home</title>').'</p>';
        self::assertSame($html, new HeadTags()->fill($html), 'a tree with no page');
    }

    public function testFillWithNoTagsEmptiesTheToken(): void
    {
        $tags = new HeadTags();

        self::assertSame('<head></head>', $tags->fill('<head>'.$tags->token().'</head>', 'App\Page'));
    }
}
