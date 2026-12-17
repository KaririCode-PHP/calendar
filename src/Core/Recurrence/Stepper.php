<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: Stepper ────────────────────────────────────────────────────
// From one period of a rule to the next.
// ─────────────────────────────────────────────────────────────────────

/**
 * Moves the cursor INTERVAL periods ahead. Below a day the step skips
 * what the rule cannot reach: a day the day parts refused is left at its
 * last step, and BYHOUR, BYMINUTE and BYSECOND at the frequency's level
 * are reached by repeated steps of the interval, as python-dateutil does,
 * so the walk stays on the lattice DTSTART + k × INTERVAL. The work done
 * is reported with the cursor, for the budget of the walk.
 *
 * Preconditions: a plan that is not empty.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     [$cursor, $work] = (new Stepper($plan))->next($cursor, filtered: false) ?? [null, 0];
 *
 * References: ADR-002; RFC 5545 §3.3.10; python-dateutil, rrule._iter.
 *
 * @internal
 */
final readonly class Stepper
{
    /** 9999-12-31 as days since 1970-01-01. */
    public const int LAST_DAY = 2932896;

    public function __construct(private Plan $plan) {}

    /**
     * The next cursor and the work it took; null past the year 9999 or
     * when no time of the day can be reached again.
     *
     * @return ?array{Cursor, int}
     */
    public function next(Cursor $cursor, bool $filtered): ?array
    {
        [$next, $work] = match ($this->plan->frequency) {
            Plan::YEARLY => [$this->years($cursor), 1],
            Plan::MONTHLY => [$this->months($cursor), 1],
            Plan::WEEKLY => [$cursor->on($cursor->day - $this->sinceWeekStart($cursor->day) + 7 * $this->plan->interval, 0), 1],
            Plan::DAILY => [$cursor->on($cursor->day + $this->plan->interval, 0), 1],
            Plan::HOURLY => $this->hours($cursor, $filtered),
            Plan::MINUTELY => $this->minutes($cursor, $filtered),
            default => $this->seconds($cursor, $filtered),
        };

        return $next === null || $next->year > 9999 || $next->day > self::LAST_DAY ? null : [$next, $work];
    }

    /** Days from the WKST day on or before $day. */
    public function sinceWeekStart(int $day): int
    {
        return (((Civil::weekday($day) - $this->plan->weekStart) % 7) + 7) % 7;
    }

    private function years(Cursor $cursor): Cursor
    {
        return new Cursor(year: $cursor->year + $this->plan->interval, month: $cursor->month, day: 0, hour: 0, minute: 0, second: 0);
    }

    private function months(Cursor $cursor): Cursor
    {
        $index = $cursor->year * 12 + $cursor->month - 1 + $this->plan->interval;

        return new Cursor(year: intdiv($index, 12), month: $index % 12 + 1, day: 0, hour: 0, minute: 0, second: 0);
    }

    /**
     * @return array{?Cursor, int}
     */
    private function hours(Cursor $cursor, bool $filtered): array
    {
        $interval = $this->plan->interval;
        $hour = $cursor->hour + ($filtered ? intdiv(23 - $cursor->hour, $interval) * $interval : 0);
        $step = $this->advance($hour, $this->plan->hours, 24);

        if ($step === null) {
            return [null, 24];
        }

        [$days, $hour, $work] = $step;

        return [$cursor->on($cursor->day + $days, $hour * 3600 + $cursor->minute * 60 + $cursor->second), $work];
    }

    /**
     * @return array{?Cursor, int}
     */
    private function minutes(Cursor $cursor, bool $filtered): array
    {
        $interval = $this->plan->interval;
        $minute = $cursor->minute + ($filtered ? intdiv(1439 - ($cursor->hour * 60 + $cursor->minute), $interval) * $interval : 0);
        [$day, $hour, $work] = [$cursor->day, $cursor->hour, 0];
        $tries = intdiv(1440, self::gcd($interval, 1440));

        for ($try = 0; $try < $tries; ++$try) {
            $step = $this->advance($minute, $this->plan->minutes, 60);

            if ($step === null) {
                return [null, $work + 60];
            }

            [$hours, $minute, $steps] = $step;
            $work += $steps;
            $day += intdiv($hour + $hours, 24);
            $hour = ($hour + $hours) % 24;

            if ($this->fits($hour, -1, -1)) {
                return [$cursor->on($day, $hour * 3600 + $minute * 60 + $cursor->second), $work];
            }
        }

        return [null, $work];
    }

    /**
     * @return array{?Cursor, int}
     */
    private function seconds(Cursor $cursor, bool $filtered): array
    {
        $interval = $this->plan->interval;
        $secondOfDay = $cursor->hour * 3600 + $cursor->minute * 60 + $cursor->second;
        $second = $cursor->second + ($filtered ? intdiv(86399 - $secondOfDay, $interval) * $interval : 0);
        [$day, $minuteOfDay, $work] = [$cursor->day, $cursor->hour * 60 + $cursor->minute, 0];
        $tries = intdiv(86400, self::gcd($interval, 86400));

        for ($try = 0; $try < $tries; ++$try) {
            $step = $this->advance($second, $this->plan->seconds, 60);

            if ($step === null) {
                return [null, $work + 60];
            }

            [$minutes, $second, $steps] = $step;
            $work += $steps;
            $day += intdiv($minuteOfDay + $minutes, 1440);
            $minuteOfDay = ($minuteOfDay + $minutes) % 1440;

            if ($this->fits(intdiv($minuteOfDay, 60), $minuteOfDay % 60, $second)) {
                return [$cursor->on($day, $minuteOfDay * 60 + $second), $work];
            }
        }

        return [null, $work];
    }

    /**
     * One step of the interval in a unit of $base, or repeated steps until
     * a value of $values when the rule names some: the carry into the
     * next unit, the new value and the steps taken.
     *
     * @param list<int> $values
     *
     * @return ?array{int, int, int}
     */
    private function advance(int $value, array $values, int $base): ?array
    {
        $interval = $this->plan->interval;

        if ($values === []) {
            return [intdiv($value + $interval, $base), ($value + $interval) % $base, 1];
        }

        $carry = 0;

        for ($step = 1; $step <= $base; ++$step) {
            $value += $interval;
            $carry += intdiv($value, $base);
            $value %= $base;

            if (in_array(needle: $value, haystack: $values, strict: true)) {
                return [$carry, $value, $step];
            }
        }

        return null;
    }

    /** True when a time of day passes BYHOUR, BYMINUTE and BYSECOND; -1 skips a part. */
    private function fits(int $hour, int $minute, int $second): bool
    {
        $plan = $this->plan;

        return ($plan->hours === [] || in_array(needle: $hour, haystack: $plan->hours, strict: true))
            && ($minute < 0 || $plan->minutes === [] || in_array(needle: $minute, haystack: $plan->minutes, strict: true))
            && ($second < 0 || $plan->seconds === [] || in_array(needle: $second, haystack: $plan->seconds, strict: true));
    }

    private static function gcd(int $first, int $second): int
    {
        while ($second !== 0) {
            [$first, $second] = [$second, $first % $second];
        }

        return $first;
    }
}
