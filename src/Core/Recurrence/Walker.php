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
 * times produced, positions of BYSETPOS.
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

    /** @var list<int> */
    private array $hourTimes;

    public function __construct(private Plan $plan)
    {
        $this->matcher = new DayMatcher($plan);
        $this->stepper = new Stepper($plan);
        $this->direct = new DirectDays($plan);
        $months = array_keys($plan->months);
        sort($months);
        $this->monthOrder = $months;
        $this->hourTimes = self::hourTimes($plan);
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
     * pays before its list is built, for the days looked at, each time of
     * each day that passes and each position of BYSETPOS: a rule can name
     * every second of a year, too many times to hold.
     *
     * @return array{list<int>, bool}
     */
    private function period(Cursor $cursor, Budget $budget): array
    {
        [$matched, $looked] = $this->matched($cursor);
        $times = $matched === [] ? [] : $this->times($cursor);
        $budget->spend($looked + count($matched) * count($times) + count($this->plan->setPositions));
        $walls = [];

        foreach ($matched as $day) {
            foreach ($times as $time) {
                $walls[] = $day * Civil::DAY + $time;
            }
        }

        if ($this->plan->setPositions !== []) {
            $walls = $this->positions($walls);
        }

        return [$walls, count($matched) !== $looked];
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
     * The seconds of the day the period holds.
     *
     * @return list<int>
     */
    private function times(Cursor $cursor): array
    {
        $plan = $this->plan;

        if ($plan->frequency < Plan::HOURLY) {
            return $plan->times;
        }

        if (!$this->valid($cursor)) {
            return [];
        }

        $hour = $cursor->hour * 3600;

        return match ($plan->frequency) {
            Plan::HOURLY => array_map(static fn(int $time): int => $hour + $time, $this->hourTimes),
            Plan::MINUTELY => array_map(static fn(int $second): int => $hour + $cursor->minute * 60 + $second, $plan->seconds),
            default => [$hour + $cursor->minute * 60 + $cursor->second],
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
     * BYSETPOS: the nth times of the period's list, ascending.
     *
     * @param list<int> $walls
     *
     * @return list<int>
     */
    private function positions(array $walls): array
    {
        $count = count($walls);
        $picked = [];

        foreach ($this->plan->setPositions as $position) {
            $index = $position > 0 ? $position - 1 : $count + $position;

            if ($index >= 0 && $index < $count) {
                $picked[] = $walls[$index];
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
     * The minutes and seconds of an HOURLY period, ascending.
     *
     * @return list<int>
     */
    private static function hourTimes(Plan $plan): array
    {
        $times = [];

        foreach ($plan->minutes as $minute) {
            foreach ($plan->seconds as $second) {
                $times[] = $minute * 60 + $second;
            }
        }

        return $times;
    }

    /**
     * @return list<int>
     */
    private static function span(int $first, int $count): array
    {
        return range($first, $first + $count - 1);
    }
}
