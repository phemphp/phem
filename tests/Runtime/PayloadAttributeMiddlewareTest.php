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
use Phem\Handler\HandlerInvoker;
use Phem\Handler\PayloadAttributeMiddleware;
use Phem\Tests\Fixtures\ClosedDates;
use Phem\Tests\Fixtures\Replies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;

/** A Symfony payload attribute on a handler parameter (see Phem\Handler\PayloadAttributeMiddleware). */
final class PayloadAttributeMiddlewareTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function attributes(): iterable
    {
        yield 'MapUploadedFile' => ['upload', 'The parameter $file of "Phem\Tests\Runtime\PayloadComponent::upload()" has the Symfony attribute #[MapUploadedFile]: a handler gets no request payload. Use Phem\Attribute\MapUploadedFile.'];
        yield 'MapRequestPayload' => ['payload', 'The parameter $dates of "Phem\Tests\Runtime\PayloadComponent::payload()" has the Symfony attribute #[MapRequestPayload]: a handler gets no request payload. Use Phem\Attribute\MapForm.'];
        yield 'MapQueryString' => ['query', 'The parameter $dates of "Phem\Tests\Runtime\PayloadComponent::query()" has the Symfony attribute #[MapQueryString]: a handler gets no request payload. Use Phem\Attribute\MapForm.'];
    }

    #[DataProvider('attributes')]
    public function testASymfonyPayloadAttributeOnAHandlerThrows(string $method, string $message): void
    {
        $this->expectExceptionMessage($message);

        self::invoker()->invoke(new PayloadComponent()->$method(...), new Event('submit'), Replies::make());
    }

    public function testTheErrorNamesAClosure(): void
    {
        $this->expectExceptionMessageMatches('/^The parameter \$file of "\{closure:.+\}\(\)" has the Symfony attribute #\[MapUploadedFile\]/');

        self::invoker()->invoke(static function (#[MapUploadedFile] UploadedFile $file): void {}, new Event('submit'), Replies::make());
    }

    public function testAHandlerWithNoSymfonyPayloadAttributeRuns(): void
    {
        self::assertSame('done', self::invoker()->invoke(static fn (Event $e): string => 'done', new Event('click'), Replies::make()));
    }

    private static function invoker(): HandlerInvoker
    {
        return new HandlerInvoker([new PayloadAttributeMiddleware()]);
    }
}

final class PayloadComponent
{
    public function upload(#[MapUploadedFile] UploadedFile $file): void
    {
    }

    public function payload(#[MapRequestPayload] ClosedDates $dates): void
    {
    }

    public function query(#[MapQueryString] ClosedDates $dates): void
    {
    }
}
