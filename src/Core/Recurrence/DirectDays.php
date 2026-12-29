<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: DirectDays ─────────────────────────────────────────────────
// The days of a YEARLY or MONTHLY period, computed instead of tested.
// ─────────────────────────────────────────────────────────────────────

/**
 * A shortcut for the commonest rules: those whose only day parts are
 * BYMONTH with either BYMONTHDAY or nth weekdays of BYDAY, as in "the
 * 15th of each month", "the second Sunday of March" (most VTIMEZONE
 * rules) or "the last Friday of the month". The days are computed from
 * the month or the year rather than found by testing each of its days;
 * the result is the one DayMatcher gives. Other rules return null and are
 * walked day by day.
 *
 * Preconditions: a YEARLY or MONTHLY plan.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $days = (new DirectDays($plan))->of(2026, 3); // [days of the 2nd Sunday of March]
 *
 * References: ADR-002; RFC 5545 §3.3.10.
 *
 * @internal
 */
final readonly class DirectDays
{
    /** No month holds a weekday more often: a higher ordinal finds no day, so it is not looked for. */
    private const int MOST_IN_A_MONTH = 5;

    private bool $applies;

    /** @var array<int> */
    private array $months;

    /** @var list<array{int, int}> */
    private array $nth;

    /** @var list<int> */
    private array $monthDays;

    public function __construct(private Plan $plan)
    {
        $this->months = array_keys($plan->months);
        $nth = array_map(static fn(int $key): array => [intdiv($key - (($key % 7) + 7) % 7, 7), (($key % 7) + 7) % 7], array_keys($plan->nthWeekdays));
        $this->nth = $plan->nthInMonth ? array_values(array_filter($nth, static fn(array $pair): bool => abs($pair[0]) <= self::MOST_IN_A_MONTH)) : $nth;
        $this->monthDays = array_keys($plan->monthDays);
        $this->applies = $plan->frequency <= Plan::MONTHLY
            && $plan->weekNumbers === []
            && $plan->yearDays === []
            && $plan->weekdays === []
            && ($plan->nthWeekdays === []) !== ($plan->monthDays === []);
    }

    /**
     * The matching days of a year, or of one month of it; null when the
     * rule is not one this shortcut covers.
     *
     * @return ?list<int>
     */
    public function of(int $year, ?int $month): ?array
    {
        if (!$this->applies) {
            return null;
        }

        if ($this->nth !== [] && !$this->plan->nthInMonth) {
            return self::sorted($this->nthOf(Civil::days(year: $year, month: 1, day: 1), Civil::isLeap($year) ? 366 : 365));
        }

        $days = [];

        foreach ($this->months($month) as $each) {
            $first = Civil::days(year: $year, month: $each, day: 1);
            $length = Civil::monthLength($year, $each);
            $days[] = $this->nth === [] ? $this->monthDaysOf($first, $length) : $this->nthOf($first, $length);
        }

        return self::sorted(array_merge(...$days));
    }

    /**
     * The months of the period: the month of a MONTHLY period if BYMONTH
     * lets it through, the months of BYMONTH or all twelve for a YEARLY
     * one.
     *
     * @return array<int>
     */
    private function months(?int $month): array
    {
        if ($month === null) {
            return $this->months === [] ? range(1, 12) : $this->months;
        }

        return $this->plan->months === [] || isset($this->plan->months[$month]) ? [$month] : [];
    }

    /**
     * @return list<int>
     */
    private function nthOf(int $first, int $length): array
    {
        $days = [];
        $last = $first + $length - 1;

        foreach ($this->nth as [$ordinal, $weekday]) {
            $day = $ordinal > 0
                ? $first + ($weekday - Civil::weekday($first) + 7) % 7 + ($ordinal - 1) * 7
                : $last - (Civil::weekday($last) - $weekday + 7) % 7 + ($ordinal + 1) * 7;

            if ($day >= $first && $day <= $last) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * @return list<int>
     */
    private function monthDaysOf(int $first, int $length): array
    {
        $days = [];

        foreach ($this->monthDays as $monthDay) {
            $position = $monthDay > 0 ? $monthDay : $length + $monthDay + 1;

            if ($position >= 1 && $position <= $length) {
                $days[] = $first + $position - 1;
            }
        }

        return $days;
    }

    /**
     * @param list<int> $days
     *
     * @return list<int>
     */
    private static function sorted(array $days): array
    {
        $unique = array_unique($days);
        sort($unique);

        return $unique;
    }
}
