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

use Phem\Listener\HeardEvent;
use Phem\Rendering\EventOutcome;
use Phem\Rendering\Tree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class EventOutcomeTest extends TestCase
{
    public function testARoundOfListenersAddsItsTreeAndKeepsTheRest(): void
    {
        [$page, $round] = [new Tree(), new Tree()];
        $first = EventOutcome::rendered($page, clearFiles: true, html: '<p>Page</p>');

        $outcome = $first->then(EventOutcome::rendered($round));

        self::assertSame([$page, $round], $outcome->trees());
        self::assertSame([$page, $round], [$outcome->first(), $outcome->last()]);
        self::assertTrue($outcome->clearFiles);
        self::assertSame('<p>Page</p>', $outcome->html);
        self::assertSame([$page], $first->trees(), 'the first outcome does not change');
    }

    public function testARedirectOfARoundEndsTheEvent(): void
    {
        $redirect = EventOutcome::redirect(new RedirectResponse('/login'));

        self::assertSame($redirect, EventOutcome::rendered(new Tree())->then($redirect));
    }

    public function testTheHeardEventsAndTheWarningsKeepTheOtherFields(): void
    {
        $tree = new Tree();
        $heard = [new HeardEvent(new \stdClass())];

        $outcome = EventOutcome::rendered($tree, clearFiles: true, html: '<p>Page</p>')->withHeard($heard)->withWarnings(['slow']);

        self::assertSame([$heard, ['slow']], [$outcome->heard, $outcome->warnings]);
        self::assertSame([[$tree], true, '<p>Page</p>'], [$outcome->trees(), $outcome->clearFiles, $outcome->html]);
    }

    public function testAnEventThatDidNotRenderHasNoTree(): void
    {
        $this->expectException(\LogicException::class);
        EventOutcome::reload()->last();
    }
}
