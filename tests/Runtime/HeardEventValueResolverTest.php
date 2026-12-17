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

use Phem\Argument\HeardEventValueResolver;
use Phem\Tests\Fixtures\Listen\CartChanged;
use Phem\Tests\Fixtures\Listen\CartEvent;
use Phem\Tests\Fixtures\Listen\CartRelayed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final class HeardEventValueResolverTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function types(): iterable
    {
        yield 'its class' => [CartChanged::class, true];
        yield 'its interface' => [CartEvent::class, true];
        yield 'another class' => [CartRelayed::class, false];
        yield 'a union' => [CartRelayed::class.'|'.CartChanged::class, true];
        yield 'a nullable union' => [CartRelayed::class.'|'.CartChanged::class.'|null', true];
        yield 'a union of other classes' => [CartRelayed::class.'|\stdClass', false];
        yield 'an intersection' => [CartChanged::class.'&'.CartEvent::class, true];
        yield 'a DNF type' => ['('.CartRelayed::class.'&'.CartEvent::class.')|'.CartChanged::class, true];
    }

    #[DataProvider('types')]
    public function testGivesTheEventToAParameterOfItsType(string $type, bool $resolved): void
    {
        $event = new CartChanged('tea');
        $request = HeardEventValueResolver::with(null, $event);

        $values = new HeardEventValueResolver()->resolve($request, new ArgumentMetadata('event', $type, false, false, null));

        self::assertSame($resolved ? [$event] : [], [...$values]);
    }

    public function testGivesNothingOutsideAListener(): void
    {
        $values = new HeardEventValueResolver()->resolve(new Request(), new ArgumentMetadata('event', CartChanged::class, false, false, null));

        self::assertSame([], [...$values]);
    }
}
