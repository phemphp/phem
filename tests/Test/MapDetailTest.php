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

namespace Phem\Tests\Test;

use Phem\Detail\InvalidDetail;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** The #[MapDetail] handlers (tests/Fixtures/app/src/Ui/Call/Board.phem). */
final class MapDetailTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAValidDetailGivesATypedObjectToTheHandler(): void
    {
        $this->visit('/board')
            ->call('#mapped', ['id' => 'c', 'index' => 0, 'list' => 'todo'])
            ->assertStatus(200)
            ->assertSelectorTextContains('#order', 'c,a,b')
            ->assertState('cards', ['c', 'a', 'b'], in: '#mapped');
    }

    public function testAnInvalidDetailIsABadRequestAndTheHandlerDoesNotRun(): void
    {
        $this->visit('/board')
            ->call('#mapped', ['id' => 'c', 'index' => -1, 'list' => 'todo'])
            ->assertStatus(400)
            // A value of the wrong type: no cast of "0" to 0.
            ->call('#mapped', ['id' => 'c', 'index' => '0'])
            ->assertStatus(400)
            // The handler did not run: the next move starts from the first order.
            ->call('#mapped', ['id' => 'b', 'index' => 2])
            ->assertStatus(200)
            ->assertSelectorTextContains('#order', 'a,c,b');
    }

    public function testADetailThatIsNotAnObjectIsABadRequest(): void
    {
        $this->visit('/board')
            ->call('#mapped', 'not a move')
            ->assertStatus(400)
            ->call('#mapped')
            ->assertStatus(400);
    }

    public function testAnInvalidDetailThrowsInAComponentTest(): void
    {
        // mount() runs the events in the test process: the exception goes to the test.
        $this->expectException(InvalidDetail::class);
        $this->expectExceptionMessage('The detail of the call is not valid: "index": This value should be either positive or zero.');

        $this->mount('App\Ui\Call\Board')->call('#mapped', ['id' => 'c', 'index' => -1]);
    }
}
