<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: DayMatcher ─────────────────────────────────────────────────
// Whether a day passes the BYMONTH … BYYEARDAY parts of a rule.
// ─────────────────────────────────────────────────────────────────────

/**
 * Tests one day against the day parts of a plan. Each part a rule
 * carries must hold; within BYDAY a day passes when it matches any entry,
 * a plain weekday or an nth weekday of its month (MONTHLY, or YEARLY with
 * BYMONTH) or of its year. A week belongs to the year that holds at least
 * four of its days, counted from WKST (RFC 5545 §3.3.10, BYWEEKNO), so
 * the first days of January may be week 52 or 53 of the year before.
 *
 * Preconditions: a day within the years 1 to 9999.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new DayMatcher($plan))->matches(Civil::days(2026, 12, 25));
 *
 * References: ADR-002; RFC 5545 §3.3.10.
 *
 * @internal
 */
final readonly class DayMatcher
{
    public function __construct(private Plan $plan) {}

    public function matches(int $day): bool
    {
        [$year, $month, $dayOfMonth] = Civil::date($day);

        return $this->inMonth($month)
            && $this->inWeek($day, $year)
            && $this->onWeekday(day: $day, year: $year, month: $month, dayOfMonth: $dayOfMonth)
            && $this->onMonthDay(year: $year, month: $month, dayOfMonth: $dayOfMonth)
            && $this->onYearDay($day, $year);
    }

    private function inMonth(int $month): bool
    {
        return $this->plan->months === [] || isset($this->plan->months[$month]);
    }

    private function inWeek(int $day, int $year): bool
    {
        if ($this->plan->weekNumbers === []) {
            return true;
        }

        $weekYear = $day < $this->weekOne($year) ? $year - 1 : ($day >= $this->weekOne($year + 1) ? $year + 1 : $year);
        $first = $this->weekOne($weekYear);
        $number = intdiv($day - $first, 7) + 1;
        $weeks = intdiv($this->weekOne($weekYear + 1) - $first, 7);

        return isset($this->plan->weekNumbers[$number]) || isset($this->plan->weekNumbers[$number - $weeks - 1]);
    }

    private function onWeekday(int $day, int $year, int $month, int $dayOfMonth): bool
    {
        $plan = $this->plan;

        if ($plan->weekdays === [] && $plan->nthWeekdays === []) {
            return true;
        }

        $weekday = Civil::weekday($day);

        if (isset($plan->weekdays[$weekday])) {
            return true;
        }

        [$position, $length] = $plan->nthInMonth
            ? [$dayOfMonth, Civil::monthLength($year, $month)]
            : [$day - Civil::days(year: $year, month: 1, day: 1) + 1, Civil::isLeap($year) ? 366 : 365];

        return isset($plan->nthWeekdays[Plan::nth(intdiv($position - 1, 7) + 1, $weekday)])
            || isset($plan->nthWeekdays[Plan::nth(-intdiv($length - $position, 7) - 1, $weekday)]);
    }

    private function onMonthDay(int $year, int $month, int $dayOfMonth): bool
    {
        if ($this->plan->monthDays === []) {
            return true;
        }

        return isset($this->plan->monthDays[$dayOfMonth]) || isset($this->plan->monthDays[$dayOfMonth - Civil::monthLength($year, $month) - 1]);
    }

    private function onYearDay(int $day, int $year): bool
    {
        if ($this->plan->yearDays === []) {
            return true;
        }

        $position = $day - Civil::days(year: $year, month: 1, day: 1) + 1;
        $length = Civil::isLeap($year) ? 366 : 365;

        return isset($this->plan->yearDays[$position]) || isset($this->plan->yearDays[$position - $length - 1]);
    }

    /** The first day of week 1 of a year: the WKST day on or before January 4th. */
    private function weekOne(int $year): int
    {
        $fourth = Civil::days(year: $year, month: 1, day: 4);

        return $fourth - (((Civil::weekday($fourth) - $this->plan->weekStart) % 7) + 7) % 7;
    }
}
