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
     * The next cursor, null past the year 9999 or when no time of the day
     * can be reached again, and the work it took, which the walk pays in
     * either case.
     *
     * @return array{?Cursor, int}
     */
    public function next(Cursor $cursor, bool $filtered): array
    {
        [$next, $work] = match ($this->plan->frequency) {
            Plan::YEARLY => [$cursor->inYear($cursor->year + $this->plan->interval), 1],
            Plan::MONTHLY => [$cursor->inMonth($cursor->year * 12 + $cursor->month - 1 + $this->plan->interval), 1],
            Plan::WEEKLY => [$cursor->onDay($cursor->day - $this->sinceWeekStart($cursor->day) + 7 * $this->plan->interval), 1],
            Plan::DAILY => [$cursor->onDay($cursor->day + $this->plan->interval), 1],
            Plan::HOURLY => $this->hours($cursor, $filtered),
            Plan::MINUTELY => $this->minutes($cursor, $filtered),
            default => $this->seconds($cursor, $filtered),
        };

        return [$next === null || $next->year > 9999 || $next->day > self::LAST_DAY ? null : $next, $work];
    }

    /** Days from the WKST day on or before $day. */
    public function sinceWeekStart(int $day): int
    {
        return (Civil::weekday($day) - $this->plan->weekStart + 7) % 7;
    }

    /**
     * @return array{?Cursor, int}
     */
    private function hours(Cursor $cursor, bool $filtered): array
    {
        $interval = $this->plan->interval;
        $hour = $cursor->hour + ($filtered ? intdiv(23 - $cursor->hour, $interval) * $interval : 0);
        [$days, $hour, $work] = $this->advance(value: $hour, values: $this->plan->hours, base: 24);

        return [$cursor->moved(day: $cursor->day + $days, hour: $hour, minute: $cursor->minute, second: $cursor->second), $work];
    }

    /**
     * @return array{?Cursor, int}
     */
    private function minutes(Cursor $cursor, bool $filtered): array
    {
        $interval = $this->plan->interval;
        $minute = $cursor->minute + ($filtered ? intdiv(1439 - ($cursor->hour * 60 + $cursor->minute), $interval) * $interval : 0);
        [$day, $hour, $work] = [$cursor->day, $cursor->hour, 0];
        $tries = intdiv(1440, Plan::gcd($interval, 1440));

        for ($try = 0; $try < $tries; ++$try) {
            [$hours, $minute, $steps] = $this->advance(value: $minute, values: $this->plan->minutes, base: 60);
            $work += $steps;
            $day += intdiv($hour + $hours, 24);
            $hour = ($hour + $hours) % 24;

            if ($this->inHours($hour)) {
                return [$cursor->moved(day: $day, hour: $hour, minute: $minute, second: $cursor->second), $work];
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
        $tries = intdiv(86400, Plan::gcd($interval, 86400));

        for ($try = 0; $try < $tries; ++$try) {
            [$minutes, $second, $steps] = $this->advance(value: $second, values: $this->plan->seconds, base: 60);
            $work += $steps;
            $day += intdiv($minuteOfDay + $minutes, 1440);
            $minuteOfDay = ($minuteOfDay + $minutes) % 1440;

            [$hour, $minute] = [intdiv($minuteOfDay, 60), $minuteOfDay % 60];

            if ($this->inHours($hour) && self::in($minute, $this->plan->minutes)) {
                return [$cursor->moved(day: $day, hour: $hour, minute: $minute, second: $second), $work];
            }
        }

        return [null, $work];
    }

    /**
     * One step of the interval in a unit of $base, or repeated steps until
     * a value of $values when the rule names some: the carry into the
     * next unit, the new value and the steps taken. Plan keeps only the
     * values the interval reaches from DTSTART, so one of them comes up
     * within $base steps; were none to, the walk would go on through
     * periods with no time, as far as its bound.
     *
     * @param list<int> $values
     *
     * @return array{int, int, int}
     */
    private function advance(int $value, array $values, int $base): array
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
                break;
            }
        }

        return [$carry, $value, min($step, $base)];
    }

    private function inHours(int $hour): bool
    {
        return self::in($hour, $this->plan->hours);
    }

    /**
     * True when a value is among those the rule names, or the rule names none.
     *
     * @param list<int> $values
     */
    private static function in(int $value, array $values): bool
    {
        return $values === [] || in_array(needle: $value, haystack: $values, strict: true);
    }
}
