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

use Phem\Test\Internal\StreamedContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `loop` of a `{% for %}` in the slots of a component in its body
 * (tests/Fixtures/app/src/Ui/Loop/LoopPage.phem).
 */
final class LoopInSlotsTest extends TestCase
{
    use FixtureApp;

    /**
     * @param list<string> $expected the content of each `<i>` of the list
     */
    #[DataProvider('lists')]
    public function testASlotReadsTheLoopOfItsCaller(string $list, array $expected): void
    {
        $response = $this->request('GET', '/loop/'.$list);
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode(), $html);
        self::assertSame($expected, self::items($html));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function lists(): iterable
    {
        yield 'a template component' => ['template', ['a 1 0 3 2 3 first -', 'b 2 1 2 1 3 - -', 'c 3 2 1 0 3 - last']];
        yield 'a function component' => ['function', ['a 1 -', 'b 2 -', 'c 3 last']];
        yield 'a class component' => ['class', ['a 1/3 -', 'b 2/3 -', 'c 3/3 last']];
        yield 'a named slot' => ['named', ['a 1', 'b 2', 'c 3']];
        yield 'a slot prop' => ['prop', ['a 1', 'b 2', 'c 3']];
        yield 'a component in the slot of a component' => ['deep', ['a 1', 'b 2', 'c 3']];
        yield 'an `if` in the slot' => ['if', ['a', 'b']];
        yield 'an attribute in the slot' => ['attribute', ['a', 'b', 'c']];
        yield 'the inner loop, when the outer loop has its own `loop`' => ['inner', ['ax 1/2', 'ay 2/2', 'bx 1/2', 'by 2/2', 'cx 1/2', 'cy 2/2']];
        yield 'the outer loop, from the inner loop' => ['parent', ['ax 1.1', 'ay 1.2', 'bx 2.1', 'by 2.2', 'cx 3.1', 'cy 3.2']];
        yield 'the loop of the caller, from a loop in the slot' => ['own', ['ax 1.1', 'ay 1.2', 'bx 2.1', 'by 2.2', 'cx 3.1', 'cy 3.2']];
        yield 'the sequence of a loop in the slot' => ['sequence', ['a1', 'b1', 'b2', 'c1', 'c2', 'c3']];
        yield 'the whole context' => ['context', ['a 1', 'b 2', 'c 3']];
    }

    /** The second component renders alone, after the loop of the page. */
    #[DataProvider('components')]
    public function testAComponentThatRendersAloneKeepsTheLoopOfItsSlot(string $list, string $expected): void
    {
        $html = (string) $this->request('GET', '/loop/'.$list)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $state), $html);
        self::assertGreaterThan(2, preg_match_all('/<button data-phem-on-click="([^"]+)"/', $html, $handlers));
        self::assertSame($expected, self::items($html)[1]);

        $response = $this->event('/loop/'.$list, ['state' => html_entity_decode($state[1]), 'signature' => $state[2], 'handler' => $handlers[1][1], 'event' => ['type' => 'click'], 'bound' => (object) []]);
        $content = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode(), $content);
        self::assertSame([$expected], self::items(json_decode($content, true, 512, \JSON_THROW_ON_ERROR)['streams']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function components(): iterable
    {
        yield 'the children' => ['class', 'b 2/3 -'];
        yield 'the children of a template component around it' => ['wrapped', 'b 2/3 -'];
        yield 'the outer loop' => ['outer', 'ay 1.2'];
        yield 'a loop on a generator' => ['generator', 'b 2'];
    }

    public function testAStreamedSuspenseKeepsTheLoopOfItsSlot(): void
    {
        $response = $this->request('GET', '/loop/suspense');

        self::assertSame(['a 1', 'b 2', 'c 3'], self::items(StreamedContent::of($response)));
    }

    /** @return list<string> */
    private static function items(string $html): array
    {
        preg_match_all('~<i[^>]*>(.*?)</i>~s', $html, $m);

        return $m[1];
    }
}
