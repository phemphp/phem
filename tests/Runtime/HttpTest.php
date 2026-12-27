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

use Phem\ClassList;
use Phem\Dom\ClassAttribute;
use Phem\Dom\TailwindClassMerger;
use Phem\Http\TurboStreams;
use Phem\Rendering\Fiber;
use Phem\Rendering\RootElement;
use Phem\Rendering\Tree;
use Phem\State\PageState;
use PHPUnit\Framework\TestCase;
use TalesFromADev\TailwindMerge\TailwindMerge;

final class HttpTest extends TestCase
{
    public function testTurboStreamsMorphTheFibers(): void
    {
        $tree = new Tree();
        $tree->begin();
        $fiber = $tree->fiber('phem1', static fn (): Fiber => new Fiber('phem1', '/A#0', 'A'));
        $fiber->begin($tree->pass);
        $fiber->rendered('<b>x</b>');

        self::assertSame('<turbo-stream action="replace" method="morph" targets="[data-phem-c=phem1]"><template><b data-phem-c="phem1">x</b></template></turbo-stream>', new TurboStreams()->updates($tree, $tree->shape));
    }

    public function testPageStateKeepsTheRouteValuesInThePathKey(): void
    {
        $state = new PageState(['phem1' => ['n' => 1]], ['id' => '7']);

        self::assertSame(['_path' => ['id' => '7'], 'phem1' => ['n' => 1]], $state->toArray());
        self::assertEquals($state, PageState::fromArray($state->toArray()));
        self::assertSame(['phem1' => ['n' => 1]], new PageState(['phem1' => ['n' => 1]])->toArray());
        self::assertSame([], PageState::fromArray(['_path' => 'not an array'])->values);
    }

    public function testPageStateKeepsTheComponentsWithBroadcastInTheSubscribedKey(): void
    {
        $state = new PageState(['phem1' => ['n' => 1]], subscribed: ['App\Inbox']);

        self::assertSame(['_subscribed' => ['App\Inbox'], 'phem1' => ['n' => 1]], $state->toArray());
        self::assertEquals($state, PageState::fromArray($state->toArray()));
        self::assertSame([], PageState::fromArray(['_subscribed' => 'not an array'])->subscribed);
    }

    public function testRootElementHasTheStateOfThePage(): void
    {
        $state = RootElement::state('{"a":"<b>"}', 'sig');
        $actions = 'click->phem#dispatch dblclick->phem#dispatch input->phem#dispatch change->phem#dispatch submit->phem#dispatch keydown->phem#dispatch keyup->phem#dispatch focusin->phem#dispatch focusout->phem#dispatch dragstart->phem#dispatch dragover->phem#dispatch drop->phem#dispatch paste->phem#dispatch contextmenu->phem#dispatch pointerdown->phem#dispatch pointerup->phem#dispatch scroll->phem#dispatch:capture phem:call->phem#dispatch:capture';
        $actions = htmlspecialchars($actions);

        self::assertSame('<div id="phem-root" data-controller="phem" data-action="'.$actions.'" data-phem-state-value="{&quot;a&quot;:&quot;&lt;b&gt;&quot;}" data-phem-signature-value="sig"><p>x</p></div>', (new RootElement())->render([], $state, '<p>x</p>'));
        self::assertSame(
            '<section data-controller="phem menu" data-action="'.$actions.' keydown.esc-&gt;menu#close" data-phem-state-value="{&quot;a&quot;:&quot;&lt;b&gt;&quot;}" data-phem-signature-value="sig" class="a b" hidden style="color: red"></section>',
            (new RootElement())->render(['tag' => 'section', 'id' => null, 'data-controller' => 'menu', 'data-action' => 'keydown.esc->menu#close', 'data-phem-state-value' => 'forged', 'className' => ['a', '', 'b'], 'hidden' => true, 'x" onclick="y' => 1, 'onClick' => 'f', 'style' => ['color' => 'red']], $state, ''),
            'the application adds attributes, but it cannot change the state or add a handler',
        );
        self::assertStringStartsWith('<main id="app" ', (new RootElement())->render(['tag' => 'main', 'id' => 'app'], $state, ''));
        self::assertStringEndsWith(' class="app px-4 bg-red-500"></div>', (new RootElement(new ClassAttribute(new TailwindClassMerger(new TailwindMerge()))))->render(['className' => ClassList::of('app px-2 bg-blue-500'), 'class' => 'px-4 bg-red-500'], $state, ''), 'the classes of <Root> merge as on an element');

        foreach (['div onclick=x', "script\n", 'phem-c'] as $tag) {
            try {
                (new RootElement())->render(['tag' => $tag], $state, '');
                self::fail(\sprintf('"%s" is not a valid tag name.', addcslashes($tag, "\n")));
            } catch (\InvalidArgumentException) {
            }
        }
    }

    public function testRootElementHasTheFlashedEvents(): void
    {
        self::assertSame('', RootElement::flash([]));
        self::assertSame(' data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Café &lt;b&gt;&quot;}}]"', RootElement::flash([['name' => 'toast', 'detail' => ['message' => 'Café <b>']]]));
        self::assertStringNotContainsString('forged', (new RootElement())->render(['data-phem-flash' => 'forged'], RootElement::state('{}', 'sig'), ''), 'the application cannot set the flashed events');
    }
}
