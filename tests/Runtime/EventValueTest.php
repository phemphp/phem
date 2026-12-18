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
use Phem\EventValue;
use Phem\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventValueTest extends TestCase
{
    public function testTheEventGivesItsValue(): void
    {
        $event = Event::fromArray(['type' => 'change', 'value' => ' 42 ']);

        self::assertSame(' 42 ', $event->value);
        self::assertSame(' 42 ', $event->value()->raw);
        self::assertSame(42, $event->value()->toInt());
        self::assertSame('42', $event->value()->toString()->trim()->toString());
    }

    public function testEmptyIsNoValue(): void
    {
        foreach ([null, '', "  \n", []] as $raw) {
            self::assertTrue(new EventValue($raw)->isEmpty(), var_export($raw, true));
        }

        foreach (['0', 'a', 0, false, ['a']] as $raw) {
            self::assertFalse(new EventValue($raw)->isEmpty(), var_export($raw, true));
        }
    }

    public function testToStringKeepsTheText(): void
    {
        self::assertSame('  Ada ', new EventValue('  Ada ')->toString()->toString());
        self::assertSame('ada', new EventValue('  Ada ')->toString()->trim()->lower()->toString());
        self::assertSame('7', new EventValue(7)->toString()->toString());
        self::assertSame('1.5', new EventValue(1.5)->toString()->toString());
        self::assertSame('', new EventValue(null)->toString()->toString());
        self::assertSame('all', new EventValue(null)->toString('all')->toString());
        self::assertSame('all', new EventValue('')->toString('all')->toString(), 'a field that the user cleared');
        self::assertSame('  ', new EventValue('  ')->toString('all')->toString(), 'the spaces are a text');
    }

    public function testToInt(): void
    {
        self::assertSame(3, new EventValue('3')->toInt());
        self::assertSame(-3, new EventValue(' -3 ')->toInt());
        self::assertSame(3, new EventValue(3)->toInt());
        self::assertSame(0, new EventValue('')->toInt());
        self::assertSame(1, new EventValue(null)->toInt(1));
        self::assertSame(1, new EventValue('  ')->toInt(1));
    }

    public function testToIntTakesTheNumbersOfANumberInput(): void
    {
        self::assertSame(5, new EventValue('05')->toInt());
        self::assertSame(-7, new EventValue('-007')->toInt());
        self::assertSame(0, new EventValue('000')->toInt(1));
        self::assertSame(5, new EventValue('5.0')->toInt());
        self::assertSame(1000, new EventValue('1e3')->toInt());
        self::assertSame(3, new EventValue(3.0)->toInt());
        self::assertSame(\PHP_INT_MAX, new EventValue((string) \PHP_INT_MAX)->toInt());
    }

    public function testToFloat(): void
    {
        self::assertSame(9.9, new EventValue('9.90')->toFloat());
        self::assertSame(3.0, new EventValue('3')->toFloat());
        self::assertSame(3.0, new EventValue(3)->toFloat());
        self::assertSame(1.5, new EventValue(1.5)->toFloat());
        self::assertSame(0.0, new EventValue('')->toFloat());
        self::assertSame(0.5, new EventValue(null)->toFloat(0.5));
        self::assertSame(0.1 + 0.2, new EventValue(0.1 + 0.2)->toFloat(), 'a float stays the same float');
    }

    public function testToBool(): void
    {
        foreach (['1', 'true', 'TRUE', ' true ', true, 1] as $raw) {
            self::assertTrue(new EventValue($raw)->toBool(), var_export($raw, true));
        }

        foreach (['0', 'false', 'False', false, 0] as $raw) {
            self::assertFalse(new EventValue($raw)->toBool(true), var_export($raw, true));
        }

        self::assertFalse(new EventValue('')->toBool());
        self::assertTrue(new EventValue(null)->toBool(true));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function htmlDates(): iterable
    {
        yield 'date' => ['2026-12-24', '2026-12-24 00:00:00.000'];
        yield 'datetime-local' => ['2026-12-24T18:30', '2026-12-24 18:30:00.000'];
        yield 'datetime-local with seconds' => ['2026-12-24T18:30:15', '2026-12-24 18:30:15.000'];
        yield 'datetime-local with milliseconds' => ['2026-12-24T18:30:15.250', '2026-12-24 18:30:15.250'];
        yield 'month' => ['2026-12', '2026-12-01 00:00:00.000'];
        yield 'week' => ['2026-W52', '2026-12-21 00:00:00.000'];
        yield 'the first week starts in the year before' => ['2026-W01', '2025-12-29 00:00:00.000'];
        yield 'time' => ['18:30', '1970-01-01 18:30:00.000'];
        yield 'time with seconds' => ['18:30:15', '1970-01-01 18:30:15.000'];
        yield 'time with one digit of the fraction' => ['18:30:15.5', '1970-01-01 18:30:15.500'];
        yield 'time with two digits of the fraction' => ['18:30:15.25', '1970-01-01 18:30:15.250'];
        yield 'a year of five digits' => ['20266-12-24', '20266-12-24 00:00:00.000'];
        yield 'a year of six digits' => ['202612-12-24', '202612-12-24 00:00:00.000'];
        yield 'a month of a year of six digits' => ['202612-02', '202612-02-01 00:00:00.000'];
        yield 'a week of a year before 1000' => ['0999-W01', '0998-12-31 00:00:00.000'];
        yield 'the last week of a year with 53 weeks' => ['2026-W53', '2026-12-28 00:00:00.000'];
        yield 'a leap day' => ['2028-02-29', '2028-02-29 00:00:00.000'];
    }

    #[DataProvider('htmlDates')]
    public function testToDateTimeReadsTheValueOfAnHtmlInput(string $raw, string $expected): void
    {
        self::assertSame($expected, new EventValue($raw)->toDateTime()?->format('Y-m-d H:i:s.v'));
    }

    public function testToDateTimeOfAnEmptyValueIsNull(): void
    {
        self::assertNull(new EventValue('')->toDateTime());
        self::assertNull(new EventValue(null)->toDateTime('d/m/Y'));
    }

    public function testToDateTimeOfAFormatHasNoTimeOfTheClock(): void
    {
        self::assertSame('2026-12-24 00:00:00.000000', new EventValue('24/12/2026')->toDateTime('d/m/Y')?->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-24 00:00:00', new EventValue('24/12/2026')->toDateTime('!d/m/Y')?->format('Y-m-d H:i:s'));
    }

    public function testToDateTimeMovesATimeThatTheTimezoneDoesNotHave(): void
    {
        // The clocks of New York go from 02:00 to 03:00 on this day.
        $date = new EventValue('2026-03-08T02:30')->toDateTime(timezone: new \DateTimeZone('America/New_York'));

        self::assertSame('2026-03-08T03:30:00-04:00', $date?->format(\DATE_ATOM));
    }

    public function testToDateTimeOfADayWithNoMidnightHasTheFieldsOfItsInstant(): void
    {
        // The clocks of Santiago go from 00:00 to 01:00 on this day.
        $timezone = new \DateTimeZone('America/Santiago');
        $date = new EventValue('2026-09-06')->toDateTime(timezone: $timezone);

        self::assertNotNull($date);
        self::assertSame('2026-09-06T01:00:00-03:00', $date->format(\DATE_ATOM));
        self::assertSame('2026-09-06', new \DateTimeImmutable($date->format(\DATE_ATOM))->setTimezone($timezone)->format('Y-m-d'));
    }

    public function testToDateTimeOfAFormatNeedsTheFourDigitsOfTheYear(): void
    {
        self::assertNull(new EventValue('24/12/26')->toDateTimeOrNull('d/m/Y'));
        self::assertSame('0026-12-24', new EventValue('24/12/0026')->toDateTimeOrNull('d/m/Y')?->format('Y-m-d'));
        self::assertSame('2026-12-24', new EventValue('24/12/26')->toDateTimeOrNull('d/m/y')?->format('Y-m-d'));
    }

    public function testOrNullGivesNullForNoValueAndForAnotherType(): void
    {
        self::assertSame(5, new EventValue('05')->toIntOrNull());
        self::assertNull(new EventValue('')->toIntOrNull());
        self::assertNull(new EventValue('abc')->toIntOrNull());
        self::assertSame(1.5, new EventValue('1.5')->toFloatOrNull());
        self::assertNull(new EventValue('1,5')->toFloatOrNull());
        self::assertTrue(new EventValue('true')->toBoolOrNull());
        self::assertNull(new EventValue('on')->toBoolOrNull());
        self::assertSame('2026-12-24', new EventValue('24/12/2026')->toDateTimeOrNull('d/m/Y')?->format('Y-m-d'));
        self::assertNull(new EventValue('24-12-2026')->toDateTimeOrNull('d/m/Y'));
        self::assertNull(new EventValue('tomorrow')->toDateTimeOrNull());
        self::assertNull(new EventValue(['a'])->toDateTimeOrNull());
    }

    public function testToDateTimeTakesAFormatAndATimezone(): void
    {
        $date = new EventValue('24/12/2026 18:30')->toDateTime('d/m/Y H:i', new \DateTimeZone('America/New_York'));

        self::assertSame('2026-12-24T18:30:00-05:00', $date?->format(\DATE_ATOM));
        self::assertSame('Europe/Paris', new EventValue('2026-12-24')->toDateTime(timezone: new \DateTimeZone('Europe/Paris'))?->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{mixed, \Closure(EventValue): mixed, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'a list is not a string' => [['a'], static fn (EventValue $v) => $v->toString(), 'it must be a string, array given'];
        yield 'a bool is not a string' => [true, static fn (EventValue $v) => $v->toString(), 'it must be a string, bool given'];
        yield 'a text is not an integer' => ['abc', static fn (EventValue $v) => $v->toInt(), 'it must be an integer, string given'];
        yield 'a text after an integer' => ['12abc', static fn (EventValue $v) => $v->toInt(), 'an integer'];
        yield 'a decimal is not an integer' => ['1.5', static fn (EventValue $v) => $v->toInt(), 'an integer'];
        yield 'a float is not an integer' => [1.5, static fn (EventValue $v) => $v->toInt(), 'it must be an integer, float given'];
        yield 'a list is not an integer' => [['1'], static fn (EventValue $v) => $v->toInt(), 'an integer'];
        yield 'a text is not a number' => ['1,5', static fn (EventValue $v) => $v->toFloat(), 'it must be a number, string given'];
        yield 'a bool is not a number' => [true, static fn (EventValue $v) => $v->toFloat(), 'a number'];
        yield 'a text is not a boolean' => ['maybe', static fn (EventValue $v) => $v->toBool(), 'it must be a boolean, string given'];
        yield 'the value of a checkbox is not its state' => ['on', static fn (EventValue $v) => $v->toBool(), 'a boolean'];
        yield 'a number that is not 0 or 1 is not a boolean' => [2, static fn (EventValue $v) => $v->toBool(), 'a boolean'];
        yield 'an integer that a float cannot hold' => ['1e30', static fn (EventValue $v) => $v->toInt(), 'an integer'];
        yield 'an integer after the largest integer' => ['9223372036854775808', static fn (EventValue $v) => $v->toInt(), 'an integer'];
        yield 'a date with a null byte' => ["2026-12-24\0", static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a date of a format with a null byte' => ["24/12/2026\0", static fn (EventValue $v) => $v->toDateTime('d/m/Y'), 'a date in the format'];
        yield 'an hour that the day does not have' => ['24:00', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a month that the year does not have' => ['2026-13', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'the week zero' => ['2026-W00', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'the year zero' => ['0000-01-01', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a year of two digits in a format' => ['24/12/26', static fn (EventValue $v) => $v->toDateTime('d/m/Y'), 'a date in the format "d/m/Y"'];
        yield 'a date with a timezone' => ['2026-12-24T18:30:00Z', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a list is not a boolean' => [['1'], static fn (EventValue $v) => $v->toBool(), 'a boolean'];
        yield 'a text is not a date' => ['tomorrow', static fn (EventValue $v) => $v->toDateTime(), 'it must be a date, string given'];
        yield 'a date without its zeros' => ['2026-1-5', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a date that does not exist' => ['2026-02-31', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a week that the year does not have' => ['2026-W54', static fn (EventValue $v) => $v->toDateTime(), 'a date'];
        yield 'a number is not a date' => [20261224, static fn (EventValue $v) => $v->toDateTime(), 'it must be a date, int given'];
        yield 'a date in another format' => ['2026-12-24', static fn (EventValue $v) => $v->toDateTime('d/m/Y'), 'it must be a date in the format "d/m/Y", string given'];
        yield 'a date of the format that does not exist' => ['31/02/2026', static fn (EventValue $v) => $v->toDateTime('d/m/Y'), 'a date in the format "d/m/Y"'];
    }

    /**
     * @param \Closure(EventValue): mixed $convert
     */
    #[DataProvider('invalidValues')]
    public function testAValueOfAnotherTypeIsABadRequest(mixed $raw, \Closure $convert, string $message): void
    {
        try {
            $convert(new EventValue($raw));
            self::fail('The value is not valid.');
        } catch (InvalidValue $e) {
            self::assertSame(400, $e->getStatusCode());
            self::assertSame($raw, $e->value);
            self::assertStringContainsString($message, $e->getMessage());
        }
    }
}
