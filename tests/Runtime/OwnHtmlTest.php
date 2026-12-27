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

use Phem\Rendering\Fiber;
use Phem\Rendering\OwnHtml;
use PHPUnit\Framework\TestCase;

/**
 * The HTML of a fiber with a placeholder for each child (see OwnHtml).
 */
final class OwnHtmlTest extends TestCase
{
    public function testEachChildHasAPlaceholder(): void
    {
        $item = self::fiber(1, '<li>One</li>');
        $text = self::fiber(2, 'Two');
        $pair = self::fiber(3, '<b>a</b><b>b</b>');
        $kept = self::fiber(4, '<li>Four</li>');
        $kept->kept = true;

        $html = '<ul>'.$item->output().' and '.$text->output().$pair->output()."\n".$kept->output().'</ul>';

        self::assertSame('<ul>'.self::placeholder(1).' and '.self::placeholder(2).self::placeholder(3)."\n".self::placeholder(4).'</ul>', OwnHtml::of($html, [$item, $text, $pair, $kept]));
    }

    public function testAnHtmlWithNoChildStaysAsItIs(): void
    {
        self::assertSame('<p>Hi</p>', OwnHtml::of('<p>Hi</p>', []));
        self::assertSame('<p>Hi</p>', OwnHtml::of('<p>Hi</p>', [self::fiber(1, '<li>Not in the markup</li>')]));
    }

    public function testAChildOfAChildIsAPartOfTheChild(): void
    {
        $inner = self::fiber(2, '<b>Inner</b>');
        $outer = self::fiber(1, '<div>'.$inner->output().'</div>');
        $wrapper = self::fiber(3, $inner->output());

        self::assertSame('<p>'.self::placeholder(1).self::placeholder(3).'</p>', OwnHtml::of('<p>'.$outer->output().$wrapper->output().'</p>', [$outer, $wrapper]));
    }

    public function testAChildThatRendersTwoTimesHasTwoPlaceholders(): void
    {
        $item = self::fiber(1, '<li>One</li>');

        self::assertSame(self::placeholder(1).'-'.self::placeholder(1), OwnHtml::of($item->output().'-'.$item->output(), [$item]));
    }

    public function testAChildThatTheMarkupChangedIsAPartOfTheOwnHtml(): void
    {
        $changed = self::fiber(1, '<li>One</li>');
        $next = self::fiber(2, '<li>Two</li>');
        $upper = str_replace('One', 'ONE', $changed->output());

        self::assertSame($upper.self::placeholder(2), OwnHtml::of($upper.$next->output(), [$changed, $next]));
    }

    public function testAFiberIdInTheMarkupIsNotAChild(): void
    {
        $item = self::fiber(1, '<li>One</li>');
        $markup = '<i data-phem-c="phem000000000001">fake</i><i data-phem-c="phem000000000009">other</i>';

        self::assertSame($markup.self::placeholder(1), OwnHtml::of($markup.$item->output(), [$item]));
        // Shorter than the child, and at the start of the HTML.
        self::assertSame(' data-phem-c="phem000000000001"', OwnHtml::of(' data-phem-c="phem000000000001"', [$item]));
    }

    public function testThePageAroundTheRootHasNoFiberId(): void
    {
        $item = self::fiber(2, '<li>One</li>');
        $page = self::fiber(1, '<body><p>Page</p></body>');
        $page->holdsRoot = true;

        self::assertSame('<html>'.self::placeholder(1).self::placeholder(2).'</html>', OwnHtml::of('<html><body><p>Page</p></body>'.$item->output().'</html>', [$page, $item]));
    }

    public function testAnEmptyChildHasNoPlaceholder(): void
    {
        $empty = self::fiber(1, '');
        $empty->holdsRoot = true;

        self::assertSame('<p>Hi</p>', OwnHtml::of('<p>Hi</p>', [$empty]));
    }

    private static function fiber(int $n, string $html): Fiber
    {
        $fiber = new Fiber(\sprintf('phem%012d', $n), (string) $n, 'App\Ui\Item');
        $fiber->rendered($html);

        return $fiber;
    }

    private static function placeholder(int $n): string
    {
        return \sprintf('<phem-c id="phem%012d"></phem-c>', $n);
    }
}
