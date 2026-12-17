<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Exception\InvalidValueException;

// ── ValueObject: Duration ────────────────────────────────────────────
// How long an event lasts, in nominal days and exact seconds.
// ─────────────────────────────────────────────────────────────────────

/**
 * The DURATION of RFC 5545 §3.3.6. Weeks and days are nominal: a day
 * ends at the same wall-clock time the next day, 23 or 25 hours later
 * when clocks change. Hours, minutes and seconds are exact. A duration of
 * an event is never negative.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Duration::parse('P1DT2H')->seconds; // 7200
 *     (new Duration(days: 14))->format(); // P2W
 *
 * References: ADR-002; RFC 5545 §3.3.6, §3.8.2.5.
 *
 * @api
 */
final readonly class Duration
{
    private const string PATTERN = '/\A\+?P(?:(\d{1,6})W|(?:(\d{1,6})D)?(?:T(?=\d)(?:(\d{1,9})H)?(?:(\d{1,9})M)?(?:(\d{1,9})S)?)?)\z/';

    /** About 27 years: far beyond any event, and safe from overflow. */
    private const int MAX_SECONDS = 999_999_999;

    public function __construct(
        public int $days = 0,
        public int $seconds = 0,
    ) {
        if ($days < 0 || $seconds < 0 || $days > 999_999 || $seconds > self::MAX_SECONDS) {
            throw InvalidValueException::invalidPeriod('a duration counts from 0 to 999999 days and from 0 to 999999999 seconds');
        }
    }

    /** RFC 5545 §3.3.6 text: P2W, P1D, PT1H30M, P1DT12H. A negative duration is refused. */
    public static function parse(string $text): self
    {
        if ($text === 'P' || $text === '+P' || preg_match(self::PATTERN, strtoupper($text), $parts) !== 1) {
            throw InvalidValueException::invalidPeriod('"' . $text . '" is not a duration of RFC 5545 §3.3.6');
        }

        $number = static fn(int $index): int => (int) ($parts[$index] ?? '0');
        $seconds = $number(3) * 3600 + $number(4) * 60 + $number(5);

        return new self(days: $number(1) * 7 + $number(2), seconds: $seconds);
    }

    public function format(): string
    {
        if ($this->seconds === 0) {
            return $this->days > 0 && $this->days % 7 === 0 ? 'P' . intdiv($this->days, 7) . 'W' : 'P' . $this->days . 'D';
        }

        $time = 'T' . self::part(intdiv($this->seconds, 3600), 'H') . self::part(intdiv($this->seconds % 3600, 60), 'M') . self::part($this->seconds % 60, 'S');

        return 'P' . self::part($this->days, 'D') . $time;
    }

    public function isZero(): bool
    {
        return $this->days === 0 && $this->seconds === 0;
    }

    private static function part(int $value, string $unit): string
    {
        return $value === 0 ? '' : $value . $unit;
    }
}
