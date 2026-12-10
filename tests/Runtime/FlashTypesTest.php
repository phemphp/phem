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

use Phem\Http\FlashTypes;
use Phem\Toast;
use Phem\ToastType;
use PHPUnit\Framework\TestCase;

final class FlashTypesTest extends TestCase
{
    public function testTheToastTypesAreAlwaysOwned(): void
    {
        $types = new FlashTypes(['notice' => 'info']);

        foreach (['info', 'success', 'warning', 'error', 'notice'] as $type) {
            self::assertTrue($types->owns($type), $type);
        }

        self::assertFalse($types->owns('alert'));
    }

    public function testAnAliasGivesTheTypeOfItsToasts(): void
    {
        $types = new FlashTypes(['danger' => 'error']);

        self::assertSame(['name' => 'toast', 'detail' => ['message' => 'Failed', 'type' => 'error']], $types->event('danger', 'Failed'));
        self::assertSame(['name' => 'toast', 'detail' => ['message' => 'Failed', 'type' => 'error']], $types->event('danger', new class implements \Stringable {
            public function __toString(): string
            {
                return 'Failed';
            }
        }));
        self::assertSame(['name' => 'toast', 'detail' => ['message' => 'Saved']], $types->event('info', new Toast('Saved')), 'a Toast keeps its fields');
        self::assertNull($types->event('alert', 'Not a toast'));
    }

    public function testFlashIsTheInverseOfEvent(): void
    {
        $types = new FlashTypes();
        $event = ['name' => 'toast', 'detail' => (new Toast('Saved', ToastType::Success, 0, 'Profile'))->detail()];

        [$type, $value] = $types->flash($event['detail']) ?? self::fail('no flash');

        self::assertSame('success', $type);
        self::assertSame($event, $types->event($type, $value));
        self::assertNull($types->flash(['message' => '']), 'a toast with no message');
    }

    public function testAnAliasMustGiveAToastType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The flash type "danger" shows toasts of the type "red", but a toast type is one of "info", "success", "warning", "error".');

        new FlashTypes(['danger' => 'red']);
    }
}
