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

use Phem\Event;
use Phem\Handler\HandlerCall;
use Phem\Handler\HandlerInvoker;
use Phem\Handler\HandlerMiddleware;
use Phem\Handler\MarkupCall;
use Phem\Tests\Fixtures\Replies;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * What a middleware gets about the call of a handler.
 */
final class HandlerCallTest extends TestCase
{
    public function testAMiddlewareGetsTheArgumentsOfTheMarkupByName(): void
    {
        $component = new AuditedList();
        $middleware = new class implements HandlerMiddleware {
            public ?HandlerCall $call = null;

            public function handle(HandlerCall $call, \Closure $next): mixed
            {
                $this->call = $call;

                return $next();
            }
        };

        $event = new Event('click');
        $reply = Replies::make();
        $handler = MarkupCall::bind($component->delete(...), ['ada']) ?? self::fail('No handler.');

        self::assertSame('deleted ada', new HandlerInvoker([$middleware])->invoke($handler, $event, $reply));

        $call = $middleware->call ?? self::fail('The middleware did not run.');
        self::assertSame(['name' => 'ada'], $call->arguments(), 'only the arguments of the markup');
        self::assertSame([$event, $reply, $component], [$call->event, $call->reply, $call->component]);
        self::assertSame('AuditedList::delete()', $call->name());
        self::assertSame('delete', $call->method()?->name);
        self::assertSame(['The deletes'], array_map(static fn (Audited $a): string => $a->message, $call->attributes(Audited::class)));
        self::assertSame(['name', 'event'], array_map(static fn (ArgumentMetadata $p): string => $p->getName(), $call->parameters()));
    }

    public function testAClosureHasNoMethod(): void
    {
        $component = new AuditedList();
        $call = new HandlerCall($component->clear(), new Event('click'), Replies::make());

        self::assertNull($call->method());
        self::assertSame($component, $call->component);
        self::assertSame('AuditedList closure', $call->name());
        self::assertSame([], $call->arguments());
        self::assertCount(1, $call->attributes(Audited::class));
    }

    public function testAStaticFunctionHasNoComponent(): void
    {
        self::assertNull(new HandlerCall(static fn () => null, new Event('click'), Replies::make())->component);
    }

    public function testTooManyArgumentsThrow(): void
    {
        $call = new HandlerCall(new AuditedList()->delete(...), new Event('click'), Replies::make(), ['ada', new Event('click'), 'more']);

        $this->expectException(\ArgumentCountError::class);
        $call->arguments();
    }
}

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Audited
{
    public function __construct(public readonly string $message)
    {
    }
}

final class AuditedList
{
    #[Audited('The deletes')]
    public function delete(string $name, Event $event): string
    {
        return 'deleted '.$name;
    }

    public function clear(): \Closure
    {
        return #[Audited('The clears')] fn (): self => $this;
    }
}
