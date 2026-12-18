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

namespace Phem;

use Symfony\Component\String\UnicodeString;

/**
 * The value of an event in the type that the handler expects (`$e->value()->toInt()`).
 *
 * The browser makes the value, so a conversion never guesses: a value that is not of the type
 * throws InvalidValue (a 400). An empty value (see isEmpty()) is not an error, because a user
 * can clear a field: it gives the default.
 *
 * The user makes the value of a text field, and a typing error is not a bad request. For such a
 * field, the `OrNull` methods give null for an empty value and for a value that is not of the
 * type, and they do not throw.
 */
final class EventValue
{
    /**
     * The time of a `time` or a `datetime-local` input, with the optional seconds and fraction.
     */
    private const TIME = '(?<hour>\d{2}):(?<minute>\d{2})(?::(?<second>\d{2})(?:\.(?<fraction>\d{1,3}))?)?';

    /**
     * The values of the HTML date and time inputs: a `date` or a `datetime-local`, a `month`, a
     * `week` and a `time`. A browser can send a year of up to six digits.
     */
    private const HTML_DATES = [
        '/^(?<year>\d{4,6})-(?<month>\d{2})-(?<day>\d{2})(?:T'.self::TIME.')?$/D',
        '/^(?<year>\d{4,6})-(?<month>\d{2})$/D',
        '/^(?<year>\d{4,6})-W(?<week>\d{2})$/D',
        '/^'.self::TIME.'$/D',
    ];

    /**
     * The largest float whose integers are all exact (2 ** 53).
     */
    private const MAX_EXACT = 9007199254740992.0;

    public function __construct(public readonly mixed $raw)
    {
    }

    /**
     * Whether there is no value: null, a string that is empty or has only spaces, or an empty
     * list.
     */
    public function isEmpty(): bool
    {
        return null === $this->raw || [] === $this->raw || (\is_string($this->raw) && '' === trim($this->raw));
    }

    /**
     * The text of the value, with the methods of symfony/string (`->trim()->lower()`). A string
     * keeps its spaces.
     *
     * @param string $default the text of no value: null or an empty string
     *
     * @throws InvalidValue when the value is not a string or a number
     */
    public function toString(string $default = ''): UnicodeString
    {
        return new UnicodeString(match (true) {
            null === $this->raw, '' === $this->raw => $default,
            \is_string($this->raw) => $this->raw,
            \is_int($this->raw), \is_float($this->raw) => (string) $this->raw,
            default => throw $this->invalid('a string'),
        });
    }

    /**
     * A number with no fraction is an integer, as a number input sends it: `05`, `5.0`, `1e3`.
     *
     * @throws InvalidValue when the value is not an integer (`"abc"`, `"1.5"`)
     */
    public function toInt(int $default = 0): int
    {
        return $this->isEmpty() ? $default : $this->int() ?? throw $this->invalid('an integer');
    }

    /**
     * The integer, or null for an empty value and for a value that is not an integer.
     */
    public function toIntOrNull(): ?int
    {
        return $this->isEmpty() ? null : $this->int();
    }

    /**
     * @throws InvalidValue when the value is not a number
     */
    public function toFloat(float $default = 0.0): float
    {
        return $this->isEmpty() ? $default : $this->float() ?? throw $this->invalid('a number');
    }

    /**
     * The number, or null for an empty value and for a value that is not a number.
     */
    public function toFloatOrNull(): ?float
    {
        return $this->isEmpty() ? null : $this->float();
    }

    /**
     * `1` and `true` are true. `0` and `false` are false. The value of a checkbox is not its
     * state (it is `on` when the checkbox is clear too): read `$e->checked`.
     *
     * @throws InvalidValue when the value is not a boolean
     */
    public function toBool(bool $default = false): bool
    {
        return $this->isEmpty() ? $default : $this->bool() ?? throw $this->invalid('a boolean');
    }

    /**
     * The boolean, or null for an empty value and for a value that is not a boolean.
     */
    public function toBoolOrNull(): ?bool
    {
        return $this->isEmpty() ? null : $this->bool();
    }

    /**
     * The date of the value, or null for an empty value.
     *
     * With no format, the value is the value of an HTML input: a `date` (`2026-12-24`), a
     * `datetime-local` (`2026-12-24T18:30`), a `month` (`2026-12`), a `week` (`2026-W52`, its
     * Monday) or a `time` (`18:30`, on 1970-01-01). The fields that the value does not have are
     * zero, also with a format.
     *
     * @param string|null $format a format of DateTimeImmutable::createFromFormat(), for a value
     *                            that is not the value of an HTML input (`'d/m/Y'`)
     *
     * @throws InvalidValue when the value is not a date in the format
     */
    public function toDateTime(?string $format = null, ?\DateTimeZone $timezone = null): ?\DateTimeImmutable
    {
        if ($this->isEmpty()) {
            return null;
        }

        return $this->date($format, $timezone) ?? throw $this->invalid(null === $format ? 'a date' : \sprintf('a date in the format "%s"', $format));
    }

    /**
     * The date, as toDateTime(), or null for an empty value and for a value that is not a date.
     */
    public function toDateTimeOrNull(?string $format = null, ?\DateTimeZone $timezone = null): ?\DateTimeImmutable
    {
        return $this->isEmpty() ? null : $this->date($format, $timezone);
    }

    private function int(): ?int
    {
        if (\is_int($this->raw)) {
            return $this->raw;
        }

        $text = \is_string($this->raw) ? trim($this->raw) : null;

        // The digits of an integer, with no zeros before them: all the integers of PHP are exact.
        if (null !== $text && 1 === preg_match('/^([+-]?)0*(\d+)$/D', $text, $match)) {
            $int = filter_var($match[1].$match[2], \FILTER_VALIDATE_INT);

            return false !== $int ? $int : null;
        }

        $float = $this->float();

        return null !== $float && floor($float) === $float && abs($float) < self::MAX_EXACT ? (int) $float : null;
    }

    private function float(): ?float
    {
        $float = match (true) {
            \is_float($this->raw), \is_int($this->raw) => (float) $this->raw,
            \is_string($this->raw) => filter_var($this->raw, \FILTER_VALIDATE_FLOAT),
            default => false,
        };

        return false !== $float && is_finite($float) ? $float : null;
    }

    private function bool(): ?bool
    {
        $value = \is_string($this->raw) ? strtolower(trim($this->raw)) : $this->raw;

        return match (true) {
            \is_bool($value) => $value,
            \in_array($value, [1, '1', 'true'], true) => true,
            \in_array($value, [0, '0', 'false'], true) => false,
            default => null,
        };
    }

    private function date(?string $format, ?\DateTimeZone $timezone): ?\DateTimeImmutable
    {
        // A null byte is an error of the parser of PHP, not a date that it refuses.
        if (!\is_string($this->raw) || str_contains($this->raw, "\0")) {
            return null;
        }

        if (null === $format) {
            return self::htmlDate($this->raw, $timezone);
        }

        // Without `!`, the fields that the format does not have are those of the current time.
        $date = \DateTimeImmutable::createFromFormat(false === strpbrk($format, '!|') ? '!'.$format : $format, $this->raw, $timezone);

        // A date that does not exist (`31/02/2026`) is a warning: the parser moves it to March.
        if (false === $date || false !== \DateTimeImmutable::getLastErrors()) {
            return null;
        }

        // `Y` reads a year of one to four digits: `24/12/26` is the year 26, with no warning. The
        // value must have the four digits of the year.
        if (1 === preg_match('/(?<!\\\\)Y/', $format) && !str_contains($this->raw, $date->format('Y'))) {
            return null;
        }

        return $date;
    }

    /**
     * The date of the value of an HTML input, or null. The date starts at 1970-01-01 00:00:00
     * and gets the fields of the value: the result does not depend on the current time. A time
     * that the timezone does not have (a daylight saving change) moves forward, as PHP does.
     */
    private static function htmlDate(string $value, ?\DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $fields = [];
        foreach (self::HTML_DATES as $pattern) {
            if (1 === preg_match($pattern, $value, $fields, \PREG_UNMATCHED_AS_NULL)) {
                break;
            }
        }

        // No pattern is the value: the last one left no field.
        if ([] === $fields) {
            return null;
        }

        $date = new \DateTimeImmutable('1970-01-01 00:00:00', $timezone);
        $year = (int) ($fields['year'] ?? 0);

        if (isset($fields['week'])) {
            $date = $date->setISODate($year, (int) $fields['week']);

            // A week that the year does not have (`2026-W54`) goes into another year.
            if ($year < 1 || (int) $date->format('o') !== $year || (int) $date->format('W') !== (int) $fields['week']) {
                return null;
            }
        } elseif (isset($fields['year'])) {
            $month = (int) $fields['month'];
            $day = (int) ($fields['day'] ?? 1);
            $date = $date->setDate($year, $month, $day);

            // A date that does not exist (`2026-02-31`) goes into another month. checkdate() has
            // no year after 32767.
            if ($year < 1 || [$year, $month, $day] !== array_map(intval(...), explode(' ', $date->format('Y n j')))) {
                return null;
            }
        }

        // PHP keeps 00:00 for a day whose midnight the timezone does not have: the text of the
        // date is then one hour before its instant. The timestamp gives the fields again.
        $date = $date->setTimestamp($date->getTimestamp());

        if (!isset($fields['hour'])) {
            return $date;
        }

        [$hour, $minute, $second] = [(int) $fields['hour'], (int) $fields['minute'], (int) ($fields['second'] ?? 0)];
        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return $date->setTime($hour, $minute, $second, (int) str_pad($fields['fraction'] ?? '', 6, '0'));
    }

    private function invalid(string $expected): InvalidValue
    {
        return new InvalidValue($expected, $this->raw);
    }
}
