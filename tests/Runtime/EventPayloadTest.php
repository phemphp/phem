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

use Phem\Http\EventPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What an event says about itself (see Phem\Http\EventPayload). */
final class EventPayloadTest extends TestCase
{
    /**
     * @param array<string, mixed> $event
     */
    #[DataProvider('events')]
    public function testWhoStartedTheEventAndWhatItCanChange(array $event, bool $byUser, bool $changesFields): void
    {
        $payload = new EventPayload(['save'], null, '', $event);

        self::assertSame($byUser, $payload->isByUser());
        self::assertSame($changesFields, $payload->changesFields());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, bool}>
     */
    public static function events(): iterable
    {
        yield 'a submit' => [['type' => 'submit', 'form' => []], true, true];
        yield 'an input' => [['type' => 'input', 'value' => 'a'], true, true];
        yield 'a click outside a form' => [['type' => 'click'], true, false];
        yield 'a click in a form' => [['type' => 'click', 'form' => []], true, true];
        yield 'a click on a checkbox' => [['type' => 'click', 'checked' => false], true, true];
        yield 'a call of then()' => [['type' => 'then'], true, true];
        yield 'a refresh' => [['type' => 'refresh', 'refresh' => true], false, false];
        yield 'a load' => [['type' => 'load'], false, false];
        yield 'a poll' => [['type' => 'poll'], false, false];
        yield 'an element that becomes visible' => [['type' => 'visible'], false, false];
    }

    public function testAnEventWithNoHandlerIsNotByTheUser(): void
    {
        $payload = new EventPayload([], null, '', ['type' => 'input', 'form' => []]);

        self::assertFalse($payload->isByUser());
        self::assertFalse($payload->changesFields());
        // The tester has no payload: it asks for the event alone.
        self::assertTrue(EventPayload::startedByUser(['type' => 'input']));
    }

    public function testTheClientHasTheSameBrowserEvents(): void
    {
        $module = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/src/phem_browser_events.js');

        self::assertStringContainsString('BROWSER_EVENTS = new Set(["'.implode('", "', EventPayload::BROWSER_EVENTS).'"])', $module);
    }
}
