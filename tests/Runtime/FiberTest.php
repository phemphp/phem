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
use PHPUnit\Framework\TestCase;

/**
 * The state of a fiber changes only with its methods.
 */
final class FiberTest extends TestCase
{
    public function testAKeptFiberDidNotRenderInThePass(): void
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');

        $fiber->begin(2);
        self::assertTrue($fiber->renderedIn(2));
        self::assertFalse($fiber->renderedIn(1));

        $fiber->keep(3);
        self::assertFalse($fiber->renderedIn(3));
    }

    public function testTheSearchOfARenderingAncestorEndsAtAKeptFiberAndAtAnotherPass(): void
    {
        [$page, $list, $row] = self::branch();
        $isPage = static fn (Fiber $ancestor): bool => $ancestor === $page;

        self::assertTrue($row->hasAncestor($isPage));
        self::assertTrue($row->hasRenderingAncestor($isPage));
        self::assertFalse($row->hasAncestor(static fn (Fiber $ancestor): bool => $ancestor === $row), 'a fiber is not its own ancestor');

        $list->keep(1);
        self::assertTrue($row->hasAncestor($isPage));
        self::assertFalse($row->hasRenderingAncestor($isPage), 'the parent is kept');

        // Only the list renders in the second pass.
        $list->begin(2);
        self::assertFalse($row->hasRenderingAncestor($isPage), 'the page rendered in the pass before');
    }

    public function testTheAncestorsOfTheRootHoldItToo(): void
    {
        [$page, $list, $row] = self::branch();

        $list->holdRoot();

        self::assertTrue($page->holdsRoot);
        self::assertTrue($list->holdsRoot);
        self::assertFalse($row->holdsRoot);
    }

    public function testTheChildrenAfterTheFirstOnesAreRemoved(): void
    {
        [$page, $list] = self::branch();
        $footer = new Fiber('phem4', '/Page#0/Footer#0', 'Footer');
        $footer->attachTo($page);

        self::assertSame([$footer], $page->removeChildrenAfter(1));
        self::assertSame([$list], $page->children);
    }

    public function testTheLastOwnHtmlIsTheOneOfTheLastRender(): void
    {
        $fiber = new Fiber('phem1', '/A#0', 'A');
        self::assertNull($fiber->lastOwnHtml());

        $fiber->begin(1);
        $fiber->renderedOwn('<p>One</p>');
        $fiber->begin(2);
        $fiber->renderedOwn('');
        self::assertSame('', $fiber->lastOwnHtml());

        $fiber->keep(3);
        self::assertSame('', $fiber->lastOwnHtml());
    }

    /**
     * @return array{Fiber, Fiber, Fiber} a page, its list and the row of the list, in the first pass
     */
    private static function branch(): array
    {
        $page = new Fiber('phem1', '/Page#0', 'Page');
        $list = new Fiber('phem2', '/Page#0/List#0', 'List');
        $row = new Fiber('phem3', '/Page#0/List#0/Row#0', 'Row');
        foreach ([$page, $list, $row] as $fiber) {
            $fiber->begin(1);
        }

        $list->attachTo($page);
        $row->attachTo($list);

        return [$page, $list, $row];
    }
}
