<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\WeekdayNum;

// ── Core: Plan ───────────────────────────────────────────────────────
// A recurrence rule with the parts DTSTART fills in, ready to walk.
// ─────────────────────────────────────────────────────────────────────

/**
 * The rule as the walk reads it. Parts the rule leaves out take their
 * value from DTSTART, as RFC 5545 §3.3.10 says ("information, not
 * contained in the rule, necessary to determine the various recurrence
 * instance start time and dates are derived from the Start Time"): a
 * YEARLY rule without day parts repeats on DTSTART's month and day, a
 * MONTHLY one on its day of the month, a WEEKLY one on its weekday, and
 * the parts finer than the frequency on DTSTART's time. The sets of
 * months, days and weeks are kept as keys for a lookup in constant time.
 *
 * Preconditions: a valid rule; a wall time within the years 1 to 9999.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $plan = Plan::compile($rule, $startWall);
 *
 * References: ADR-002; RFC 5545 §3.3.10; python-dateutil, rrule
 * (the defaults and the BYxxx table this walk follows).
 *
 * @internal
 */
final readonly class Plan
{
    public const int YEARLY = 0;

    public const int MONTHLY = 1;

    public const int WEEKLY = 2;

    public const int DAILY = 3;

    public const int HOURLY = 4;

    public const int MINUTELY = 5;

    public const int SECONDLY = 6;

    /**
     * @param array<int, true> $months
     * @param array<int, true> $weekNumbers
     * @param array<int, true> $yearDays
     * @param array<int, true> $monthDays
     * @param array<int, true> $weekdays
     * @param array<int, true> $nthWeekdays keyed by nth()
     * @param list<int> $hours
     * @param list<int> $minutes
     * @param list<int> $seconds
     * @param list<int> $setPositions
     * @param list<int> $times seconds of the day, ascending, below HOURLY
     */
    private function __construct(
        public int $frequency,
        public int $interval,
        public int $weekStart,
        public array $months,
        public array $weekNumbers,
        public array $yearDays,
        public array $monthDays,
        public array $weekdays,
        public array $nthWeekdays,
        public array $hours,
        public array $minutes,
        public array $seconds,
        public array $setPositions,
        public array $times,
        public bool $nthInMonth,
        public bool $empty,
    ) {}

    public static function compile(RecurrenceRule $rule, int $startWall): self
    {
        $frequency = $rule->frequency->rank();
        [$months, $monthDays, $weekdays] = self::implicitDays(rule: $rule, frequency: $frequency, startWall: $startWall);
        [$hours, $minutes, $seconds, $empty] = self::clock(rule: $rule, frequency: $frequency, startWall: $startWall);
        [$plain, $nth] = self::weekdays($rule->byDay);

        return new self(
            frequency: $frequency,
            interval: $rule->interval,
            weekStart: $rule->weekStart->index(),
            months: self::keys($months),
            weekNumbers: self::keys($rule->byWeekNo),
            yearDays: self::keys($rule->byYearDay),
            monthDays: self::keys($monthDays),
            weekdays: self::keys([...$weekdays, ...$plain]),
            nthWeekdays: self::keys($nth),
            hours: $hours,
            minutes: $minutes,
            seconds: $seconds,
            setPositions: array_values(array_unique($rule->bySetPos)),
            times: $frequency < self::HOURLY ? self::times(hours: $hours, minutes: $minutes, seconds: $seconds) : [],
            nthInMonth: $frequency === self::MONTHLY || ($frequency === self::YEARLY && $months !== []),
            empty: $empty,
        );
    }

    /** The key of the nth weekday of a period: an ordinal and a weekday from 0 (Monday). */
    public static function nth(int $ordinal, int $weekday): int
    {
        return $ordinal * 7 + $weekday;
    }

    /**
     * BYMONTH, BYMONTHDAY and the weekdays DTSTART gives a rule without
     * BYWEEKNO, BYYEARDAY, BYMONTHDAY and BYDAY.
     *
     * @return array{list<int>, list<int>, list<int>}
     */
    private static function implicitDays(RecurrenceRule $rule, int $frequency, int $startWall): array
    {
        [, $month, $day] = Civil::parts($startWall);
        $explicit = $rule->byWeekNo !== [] || $rule->byYearDay !== [] || $rule->byMonthDay !== [] || $rule->byDay !== [];

        return match (true) {
            $explicit || $frequency > self::WEEKLY => [$rule->byMonth, $rule->byMonthDay, []],
            $frequency === self::YEARLY => [$rule->byMonth === [] ? [$month] : $rule->byMonth, [$day], []],
            $frequency === self::MONTHLY => [$rule->byMonth, [$day], []],
            default => [$rule->byMonth, [], [Civil::weekday(Civil::dayOf($startWall))]],
        };
    }

    /**
     * The hours, minutes and seconds of the rule, and whether the rule can
     * reach none of them; a part finer than the frequency defaults to
     * DTSTART's, and at the frequency's own level only the values its
     * interval can reach stay.
     *
     * @return array{list<int>, list<int>, list<int>, bool}
     */
    private static function clock(RecurrenceRule $rule, int $frequency, int $startWall): array
    {
        [, , , $hour, $minute, $second] = Civil::parts($startWall);
        $parts = [
            self::part(values: $rule->byHour, start: $hour, level: [$frequency, self::HOURLY, 24, $rule->interval]),
            self::part(values: $rule->byMinute, start: $minute, level: [$frequency, self::MINUTELY, 60, $rule->interval]),
            self::part(values: $rule->bySecond, start: $second, level: [$frequency, self::SECONDLY, 60, $rule->interval]),
        ];

        return [$parts[0] ?? [], $parts[1] ?? [], $parts[2] ?? [], in_array(needle: null, haystack: $parts, strict: true)];
    }

    /**
     * @param list<int> $values
     * @param array{int, int, int, int} $level the frequency, the level of this part, its base and the interval
     *
     * @return ?list<int>
     */
    private static function part(array $values, int $start, array $level): ?array
    {
        [$frequency, $own, $base, $interval] = $level;

        if ($values === []) {
            return $frequency < $own ? [$start] : [];
        }

        $sorted = array_unique($values);
        sort($sorted);

        if ($frequency !== $own) {
            return $sorted;
        }

        $step = self::gcd($interval, $base);
        $reachable = array_values(array_filter($sorted, static fn(int $value): bool => ($value - $start) % $step === 0));

        return $reachable === [] ? null : $reachable;
    }

    /**
     * Plain weekdays and the nth-weekday keys of BYDAY.
     *
     * @param list<WeekdayNum> $days
     *
     * @return array{list<int>, list<int>}
     */
    private static function weekdays(array $days): array
    {
        $plain = [];
        $nth = [];

        foreach ($days as $day) {
            if ($day->ordinal === 0) {
                $plain[] = $day->weekday->index();
            } else {
                $nth[] = self::nth($day->ordinal, $day->weekday->index());
            }
        }

        return [$plain, $nth];
    }

    /**
     * The product of hours, minutes and seconds, each ascending, is
     * ascending.
     *
     * @param list<int> $hours
     * @param list<int> $minutes
     * @param list<int> $seconds
     *
     * @return list<int>
     */
    private static function times(array $hours, array $minutes, array $seconds): array
    {
        $times = [];

        foreach ($hours as $hour) {
            foreach ($minutes as $minute) {
                foreach ($seconds as $second) {
                    $times[] = $hour * 3600 + $minute * 60 + $second;
                }
            }
        }

        return $times;
    }

    /**
     * @param list<int> $values
     *
     * @return array<int, true>
     */
    private static function keys(array $values): array
    {
        return array_fill_keys($values, true);
    }

    /** The greatest common divisor of two positive integers. */
    public static function gcd(int $first, int $second): int
    {
        while ($second !== 0) {
            [$first, $second] = [$second, $first % $second];
        }

        return $first;
    }
}
