<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: Civil ──────────────────────────────────────────────────────
// Proleptic Gregorian dates as day counts, without DateTime objects.
// ─────────────────────────────────────────────────────────────────────

/**
 * Converts between a civil date and the number of days since 1970-01-01,
 * and between a wall time and seconds, so the recurrence engine counts
 * days with integers instead of allocating a DateTime for every candidate.
 * A "wall" timestamp is the local time of day read as if it were UTC: it
 * has no time zone and never skips or repeats an hour.
 *
 * Preconditions: years from 1 to 9999.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Civil::days(2026, 12, 17); // 20804
 *
 * References: ADR-002; H. Hinnant, "chrono-Compatible Low-Level Date
 * Algorithms" (days_from_civil, civil_from_days).
 *
 * @internal
 */
final readonly class Civil
{
    public const int DAY = 86400;

    /** Days since 1970-01-01 of the date. */
    public static function days(int $year, int $month, int $day): int
    {
        $year -= $month <= 2 ? 1 : 0;
        $era = intdiv($year >= 0 ? $year : $year - 399, 400);
        $yearOfEra = $year - $era * 400;
        $dayOfYear = intdiv(153 * ($month + ($month > 2 ? -3 : 9)) + 2, 5) + $day - 1;
        $dayOfEra = $yearOfEra * 365 + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100) + $dayOfYear;

        return $era * 146097 + $dayOfEra - 719468;
    }

    /**
     * The date of a day count.
     *
     * @return array{int, int, int} year, month, day
     */
    public static function date(int $days): array
    {
        $days += 719468;
        $era = intdiv($days >= 0 ? $days : $days - 146096, 146097);
        $dayOfEra = $days - $era * 146097;
        $yearOfEra = intdiv($dayOfEra - intdiv($dayOfEra, 1460) + intdiv($dayOfEra, 36524) - intdiv($dayOfEra, 146096), 365);
        $dayOfYear = $dayOfEra - (365 * $yearOfEra + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100));
        $monthIndex = intdiv(5 * $dayOfYear + 2, 153);
        $day = $dayOfYear - intdiv(153 * $monthIndex + 2, 5) + 1;
        $month = $monthIndex + ($monthIndex < 10 ? 3 : -9);

        return [$yearOfEra + $era * 400 + ($month <= 2 ? 1 : 0), $month, $day];
    }

    /** 0 for Monday up to 6 for Sunday. */
    public static function weekday(int $days): int
    {
        return (($days % 7) + 10) % 7;
    }

    public static function isLeap(int $year): bool
    {
        return ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
    }

    public static function monthLength(int $year, int $month): int
    {
        return $month === 2 ? (self::isLeap($year) ? 29 : 28) : [31, 0, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
    }

    /** The day of a wall timestamp, as days since 1970-01-01. */
    public static function dayOf(int $wall): int
    {
        return intdiv($wall - self::secondOfDay($wall), self::DAY);
    }

    /** The second of the day of a wall timestamp, from 0 to 86399. */
    public static function secondOfDay(int $wall): int
    {
        return (($wall % self::DAY) + self::DAY) % self::DAY;
    }

    /**
     * The parts of a wall timestamp.
     *
     * @return array{int, int, int, int, int, int} year, month, day, hour, minute, second
     */
    public static function parts(int $wall): array
    {
        $days = self::dayOf($wall);
        $seconds = $wall - $days * self::DAY;
        [$year, $month, $day] = self::date($days);

        return [$year, $month, $day, intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60];
    }

    public static function wall(int $days, int $hour, int $minute, int $second): int
    {
        return $days * self::DAY + $hour * 3600 + $minute * 60 + $second;
    }
}
