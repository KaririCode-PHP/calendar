<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use Generator;

// ── Core: Walker ─────────────────────────────────────────────────────
// The wall-clock times a recurrence rule produces, in order.
// ─────────────────────────────────────────────────────────────────────

/**
 * Walks a rule period by period: the days of the period that pass the day
 * parts, each at every time of the period, then BYSETPOS over that list,
 * as RFC 5545 §3.3.10 orders the parts ("BYxxx rule parts modify the
 * recurrence in some manner … expand or limit"). Times come out as wall
 * clock, ascending, from DTSTART on; DTSTART itself comes out only when
 * the rule produces it, and COUNT, UNTIL and the zone are the caller's.
 * A YEARLY walk with BYMONTH looks at the days of those months only. The
 * walk stops after the last time not later than $endWall, and charges
 * the budget for its steps before it takes them: periods, days looked at,
 * times produced, or the positions of BYSETPOS that name them.
 * near() starts the walk at the period before a wall time instead of at
 * DTSTART, on the same lattice; a caller counting instances (COUNT) must
 * start at DTSTART.
 *
 * Preconditions: a wall time within the years 1 to 9999.
 *
 * Thread-safety: immutable; each walk is a generator of its own.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     foreach ($walker->walls($walker->near($startWall, $windowWall), $startWall, $endWall, $budget) as $wall) {
 *         // …
 *     }
 *
 * References: ADR-002; RFC 5545 §3.3.10; python-dateutil, rrule._iter.
 *
 * @internal
 */
final readonly class Walker
{
    private DayMatcher $matcher;

    private Stepper $stepper;

    private DirectDays $direct;

    /** @var list<int> */
    private array $monthOrder;

    public function __construct(private Plan $plan)
    {
        $this->matcher = new DayMatcher($plan);
        $this->stepper = new Stepper($plan);
        $this->direct = new DirectDays($plan);
        $months = array_keys($plan->months);
        sort($months);
        $this->monthOrder = $months;
    }

    /**
     * @return Generator<int, int, mixed, void>
     */
    public function walls(Cursor $cursor, int $startWall, int $endWall, Budget $budget): Generator
    {
        $current = $this->plan->empty ? null : $cursor;

        while ($current !== null && $this->begins($current) <= $endWall) {
            [$walls, $filtered] = $this->period($current, $budget);

            foreach ($walls as $wall) {
                if ($wall > $endWall) {
                    return;
                }

                if ($wall >= $startWall) {
                    yield $wall;
                }
            }

            [$current, $work] = $this->stepper->next($current, $filtered);
            $budget->spend($work);
        }
    }

    /** The cursor of the last period that begins on or before $targetWall, on the lattice of DTSTART. */
    public function near(int $startWall, int $targetWall): Cursor
    {
        $first = Cursor::at($startWall);

        return match ($this->plan->frequency) {
            Plan::YEARLY => $this->nearYear($first, $targetWall),
            Plan::MONTHLY => $this->nearMonth($first, $targetWall),
            Plan::WEEKLY => $this->nearWeek($first, Civil::dayOf($targetWall)),
            Plan::DAILY => $first->onDay($first->day + $this->steps(Civil::dayOf($targetWall) - $first->day)),
            default => $this->nearTime($startWall, $targetWall),
        };
    }

    /** The midnight that starts the period's first day: a lower bound of the times it holds. */
    private function begins(Cursor $cursor): int
    {
        $day = match ($this->plan->frequency) {
            Plan::YEARLY => Civil::days(year: $cursor->year, month: 1, day: 1),
            Plan::MONTHLY => Civil::days(year: $cursor->year, month: $cursor->month, day: 1),
            default => $cursor->day,
        };

        return $day * Civil::DAY;
    }

    /**
     * The times of one period and whether a day was refused. The period
     * pays before anything is built, for the days looked at and each time
     * of each day that passes: a rule can name every second of a year, too
     * many times to hold. With BYSETPOS it pays for the positions instead,
     * because only the times they name are built.
     *
     * @return array{list<int>, bool}
     */
    private function period(Cursor $cursor, Budget $budget): array
    {
        [$matched, $looked] = $this->matched($cursor);
        [$hours, $minutes, $seconds] = $matched === [] ? [[], [], []] : $this->clock($cursor);
        $each = count($hours) * count($minutes) * count($seconds);
        $filtered = count($matched) !== $looked;

        if ($this->plan->setPositions !== []) {
            $budget->spend($looked + count($this->plan->setPositions));

            return [$this->positions(days: array_values($matched), clock: [$hours, $minutes, $seconds], each: $each), $filtered];
        }

        $budget->spend($looked + count($matched) * $each);
        $times = Plan::times(hours: $hours, minutes: $minutes, seconds: $seconds);
        $walls = [];

        foreach ($matched as $day) {
            foreach ($times as $time) {
                $walls[] = $day * Civil::DAY + $time;
            }
        }

        return [$walls, $filtered];
    }

    /**
     * The days of the period that pass the day parts, computed when the
     * rule allows it and tested one by one otherwise, and how many days
     * were looked at.
     *
     * @return array{array<int>, int}
     */
    private function matched(Cursor $cursor): array
    {
        $direct = $this->direct->of($cursor->year, $this->plan->frequency === Plan::MONTHLY ? $cursor->month : null);

        if ($direct !== null) {
            return [$direct, count($direct)];
        }

        $days = $this->days($cursor);

        return [array_filter($days, $this->matcher->matches(...)), count($days)];
    }

    /**
     * @return list<int>
     */
    private function days(Cursor $cursor): array
    {
        return match ($this->plan->frequency) {
            Plan::YEARLY => $this->yearDays($cursor->year),
            Plan::MONTHLY => self::span(Civil::days(year: $cursor->year, month: $cursor->month, day: 1), Civil::monthLength($cursor->year, $cursor->month)),
            Plan::WEEKLY => self::span($cursor->day, 7 - $this->stepper->sinceWeekStart($cursor->day)),
            default => [$cursor->day],
        };
    }

    /**
     * @return list<int>
     */
    private function yearDays(int $year): array
    {
        if ($this->monthOrder === []) {
            return self::span(Civil::days(year: $year, month: 1, day: 1), Civil::isLeap($year) ? 366 : 365);
        }

        $spans = [];

        foreach ($this->monthOrder as $month) {
            $spans[] = self::span(Civil::days(year: $year, month: $month, day: 1), Civil::monthLength($year, $month));
        }

        return array_merge(...$spans);
    }

    /**
     * The hours, minutes and seconds the period holds, each ascending.
     *
     * @return array{list<int>, list<int>, list<int>}
     */
    private function clock(Cursor $cursor): array
    {
        $plan = $this->plan;

        if ($plan->frequency < Plan::HOURLY) {
            return [$plan->hours, $plan->minutes, $plan->seconds];
        }

        if (!$this->valid($cursor)) {
            return [[], [], []];
        }

        return match ($plan->frequency) {
            Plan::HOURLY => [[$cursor->hour], $plan->minutes, $plan->seconds],
            Plan::MINUTELY => [[$cursor->hour], [$cursor->minute], $plan->seconds],
            default => [[$cursor->hour], [$cursor->minute], [$cursor->second]],
        };
    }

    /** True when the cursor's time passes the parts at and above the frequency's level. */
    private function valid(Cursor $cursor): bool
    {
        $plan = $this->plan;

        return ($plan->hours === [] || in_array(needle: $cursor->hour, haystack: $plan->hours, strict: true))
            && ($plan->frequency < Plan::MINUTELY || $plan->minutes === [] || in_array(needle: $cursor->minute, haystack: $plan->minutes, strict: true))
            && ($plan->frequency < Plan::SECONDLY || $plan->seconds === [] || in_array(needle: $cursor->second, haystack: $plan->seconds, strict: true));
    }

    /**
     * BYSETPOS: the nth times of the period, ascending. Each position
     * names its day, hour, minute and second, so the list of the period is
     * not built.
     *
     * @param list<int> $days
     * @param array{list<int>, list<int>, list<int>} $clock hours, minutes and seconds
     * @param int $each the times of one day
     *
     * @return list<int>
     */
    private function positions(array $days, array $clock, int $each): array
    {
        [$hours, $minutes, $seconds] = $clock;
        $count = count($days) * $each;
        $picked = [];

        foreach ($this->plan->setPositions as $position) {
            $index = $position > 0 ? $position - 1 : $count + $position;

            if ($index >= 0 && $index < $count) {
                $minute = intdiv($index % $each, count($seconds));
                $picked[] = $days[intdiv($index, $each)] * Civil::DAY + $hours[intdiv($minute, count($minutes))] * 3600 + $minutes[$minute % count($minutes)] * 60 + $seconds[$index % count($seconds)];
            }
        }

        $chosen = array_unique($picked);
        sort($chosen);

        return $chosen;
    }

    private function nearYear(Cursor $first, int $targetWall): Cursor
    {
        return $first->inYear($first->year + $this->steps(Civil::parts($targetWall)[0] - $first->year));
    }

    private function nearMonth(Cursor $first, int $targetWall): Cursor
    {
        [$year, $month] = Civil::parts($targetWall);
        $index = $first->year * 12 + $first->month - 1;

        return $first->inMonth($index + $this->steps($year * 12 + $month - 1 - $index));
    }

    private function nearWeek(Cursor $first, int $targetDay): Cursor
    {
        $weekStart = $first->day - $this->stepper->sinceWeekStart($first->day);
        $span = 7 * $this->plan->interval;

        if ($targetDay < $weekStart + $span) {
            return $first;
        }

        return $first->onDay($weekStart + intdiv($targetDay - $weekStart, $span) * $span);
    }

    /** HOURLY, MINUTELY and SECONDLY: DTSTART plus a multiple of the interval, in hours, minutes or seconds. */
    private function nearTime(int $startWall, int $targetWall): Cursor
    {
        $unit = [Plan::HOURLY => 3600, Plan::MINUTELY => 60][$this->plan->frequency] ?? 1;

        return Cursor::at($startWall + $this->steps(intdiv($targetWall - $startWall, $unit)) * $unit);
    }

    /** The largest multiple of the interval that does not pass a distance. */
    private function steps(int $distance): int
    {
        $interval = $this->plan->interval;

        return intdiv(max(0, $distance), $interval) * $interval;
    }

    /**
     * @return list<int>
     */
    private static function span(int $first, int $count): array
    {
        return range($first, $first + $count - 1);
    }
}
