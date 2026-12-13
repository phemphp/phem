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

use Phem\Validation;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    public function testWithoutDropsThePathAndTheFieldsUnderIt(): void
    {
        $validation = new Validation(
            touched: ['draft.lines', 'draft.lines.0.qty', 'draft.lines.1.product', 'draft.customer', 'draft.linesX'],
            errors: ['draft.lines.0.qty' => 'Give a quantity above 0.', 'draft.customer' => 'Give a customer.'],
            form: ['draft.lines' => 'Add a line.', 'draft.linesX' => 'Bad.'],
            added: ['draft.lines.1.product' => 'Sold out.'],
            rejected: ['draft.lines.0.qty', 'draft.customer'],
        );

        $without = $validation->without('draft.lines');

        self::assertFalse($without->touched('draft.lines.0.qty'));
        self::assertTrue($without->touched('draft.customer'));
        self::assertTrue($without->touched('draft.linesX'));
        self::assertSame(['draft.customer' => 'Give a customer.', 'draft.linesX' => 'Bad.'], $without->errors());
        self::assertSame(['draft.customer'], $without->rejected());
        self::assertSame([
            'touched' => ['draft.customer', 'draft.linesX'],
            'errors' => ['draft.customer' => 'Give a customer.'],
            'form' => ['draft.linesX' => 'Bad.'],
        ], $without->toState());
    }

    public function testWithoutShiftsNothing(): void
    {
        $validation = new Validation(touched: ['draft.lines.2.qty'], errors: ['draft.lines.2.qty' => 'Give a quantity above 0.']);

        $without = $validation->without('draft.lines.1');

        self::assertSame(['touched' => ['draft.lines.2.qty'], 'errors' => ['draft.lines.2.qty' => 'Give a quantity above 0.']], $without->toState(), 'the item 2 does not move to the index 1');
        self::assertSame([], $validation->without('draft.lines')->toState());
    }

    public function testWithoutKeepsTheGroups(): void
    {
        $without = new Validation(touched: ['draft.lines.0.qty'], groups: ['Default'])->without('draft.lines');

        self::assertSame(['Default'], $without->groups());
        self::assertTrue($without->touched('any'));
    }

    public function testWithoutIsImmutable(): void
    {
        $validation = new Validation(touched: ['draft.lines.0.qty'], errors: ['draft.lines.0.qty' => 'Give a quantity above 0.']);

        $without = $validation->without('draft.lines');

        self::assertNotSame($validation, $without);
        self::assertSame(['draft.lines.0.qty' => 'Give a quantity above 0.'], $validation->errors());
        self::assertSame([], $without->errors());
    }

    public function testWithoutAParentKeepsTheParent(): void
    {
        $validation = new Validation(touched: ['draft']);

        self::assertSame($validation, $validation->without('draft.lines'), 'nothing changes');
        self::assertTrue($validation->without('draft.lines')->touched('draft'));
        self::assertTrue($validation->without('draft.lines')->touched('draft.lines.0.qty'), 'the touched parent covers the fields under the path');
    }

    public function testWithoutTakesThePathOfTheTemplate(): void
    {
        $validation = new Validation(
            touched: ['draft.lines.0.qty', 'draft.lines.1.qty'],
            errors: ['draft.lines.0.qty' => 'Give a quantity above 0.', 'draft.lines.1.qty' => 'Give a quantity above 0.'],
        );

        self::assertSame(['touched' => ['draft.lines.1.qty'], 'errors' => ['draft.lines.1.qty' => 'Give a quantity above 0.']], $validation->without('draft.lines[0]')->toState());
        self::assertSame([], $validation->without('draft[lines]')->toState());
    }

    public function testWithoutValidatesAgain(): void
    {
        $validation = new Validation(touched: ['draft.lines.0.qty', 'draft.customer'], fields: ['draft' => ['customer' => '']]);

        self::assertFalse($validation->needsValidation(['draft' => ['customer' => '']]));
        self::assertTrue($validation->without('draft.lines')->needsValidation(['draft' => ['customer' => '']]), 'the values of the errors are gone');
    }
}
