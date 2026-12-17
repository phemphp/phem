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

use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A component in a keyed element (`<li key={{ name }}><Counter /></li>`), in a keyed template
 * component, or in the slot of a keyed tag, gets the key in its fiber id: it keeps its state with
 * its item.
 */
final class KeyScopesTest extends KernelTestCase
{
    use InteractsWithPhem;

    // Compiled from tests/Fixtures/app by phemc (PHPStan does not see it).
    private const LIST = 'App\Ui\Keyed\KeyedList';

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAComponentInAKeyedElementKeepsItsStateWhenAnItemBeforeItGoesAway(): void
    {
        $this->mount(self::LIST)
            ->click('#hit-b')
            ->click('#hit-b')
            ->click('#hit-c')
            ->assertSelectorTextContains('#hit-b', 'b: 2')
            ->click('#remove')
            // With a fiber id from its position, b got the state of a, and c the state of b.
            ->assertSelectorTextContains('#hit-b', 'b: 2')
            ->assertSelectorTextContains('#hit-c', 'c: 1');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function places(): iterable
    {
        yield 'the slot of a keyed tag' => ['row-'];
        yield 'the markup of a keyed template component' => ['cell-'];
        yield 'a slot that a keyed element prints' => ['slot-'];
        yield 'a keyed element with a spread' => ['spread-'];
    }

    #[DataProvider('places')]
    public function testAComponentKeepsItsStateIn(string $prefix): void
    {
        $this->mount(self::LIST)
            ->click('#hit-'.$prefix.'b')
            ->click('#remove')
            ->assertSelectorTextContains('#hit-'.$prefix.'b', $prefix.'b: 1')
            ->assertSelectorTextContains('#hit-'.$prefix.'c', $prefix.'c: 0');
    }

    public function testTwoListsWithTheSameKeysKeepTheirFibersApart(): void
    {
        $this->mount(self::LIST)
            ->click('#hit-a')
            ->click('#remove')
            // With one counter for the key in the component, the other `a` took the fiber of `a`.
            ->assertSelectorTextContains('#hit-other-a', 'other-a: 0');
    }

    public function testTheFallbackOfABoundaryIsNotInTheKeyScopeOfTheItemThatThrew(): void
    {
        $tester = $this->mount(self::LIST);
        $fallback = $tester->document()->querySelector('#hit-fallback')?->getAttribute('data-phem-c');

        // The item that throws changes from `a` to `b`: in the key scope of the item, the fallback
        // would get another fiber.
        $tester->click('#remove');

        self::assertNotNull($fallback);
        self::assertSame($fallback, $tester->document()->querySelector('#hit-fallback')?->getAttribute('data-phem-c'));
    }

    public function testEachComponentHasItsOwnFiber(): void
    {
        $ids = [];
        foreach ($this->mount(self::LIST)->document()->querySelectorAll('[data-phem-c]') as $element) {
            $ids[] = $element->getAttribute('data-phem-c');
        }

        // The page, the 3 counters of each of the 6 lists, the explicit and the scoped counters,
        // the boundary and its fallback.
        self::assertCount(1 + 18 + 2 + 2, $ids);
        self::assertSame($ids, array_values(array_unique($ids)));
    }
}
