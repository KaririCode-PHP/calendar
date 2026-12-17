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
 * the budget for its steps: periods, days looked at, times produced.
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
            [$walls, $filtered, $work] = $this->period($current);
            $budget->spend($work);

            foreach ($walls as $wall) {
                if ($wall > $endWall) {
                    return;
                }

                if ($wall >= $startWall) {
                    yield $wall;
                }
            }

            [$current, $work] = $this->stepper->next($current, $filtered) ?? [null, 0];
            $budget->spend($work);
        }
    }

    /** The cursor of the last period that begins on or before $targetWall, on the lattice of DTSTART. */
    public function near(int $startWall, int $targetWall): Cursor
    {
        $first = Cursor::at($startWall);

        if ($targetWall <= $startWall) {
            return $first;
        }

        return match ($this->plan->frequency) {
            Plan::YEARLY => $this->nearYear($first, $targetWall),
            Plan::MONTHLY => $this->nearMonth($first, $targetWall),
            Plan::WEEKLY => $this->nearWeek($first, Civil::dayOf($targetWall)),
            Plan::DAILY => $first->on($first->day + $this->steps(Civil::dayOf($targetWall) - $first->day), 0),
            default => $this->nearTime($startWall, $targetWall),
        };
    }

    /** Where a period begins: a lower bound of the times it holds. */
    private function begins(Cursor $cursor): int
    {
        $secondOfDay = $cursor->hour * 3600 + $cursor->minute * 60 + $cursor->second;

        return match ($this->plan->frequency) {
            Plan::YEARLY => Civil::days(year: $cursor->year, month: 1, day: 1) * Civil::DAY,
            Plan::MONTHLY => Civil::days(year: $cursor->year, month: $cursor->month, day: 1) * Civil::DAY,
            Plan::WEEKLY, Plan::DAILY => $cursor->day * Civil::DAY,
            Plan::HOURLY => $cursor->day * Civil::DAY + $cursor->hour * 3600,
            Plan::MINUTELY => $cursor->day * Civil::DAY + $cursor->hour * 3600 + $cursor->minute * 60,
            default => $cursor->day * Civil::DAY + $secondOfDay,
        };
    }

    /**
     * The times of one period, whether a day was refused, and the work.
     *
     * @return array{list<int>, bool, int}
     */
    private function period(Cursor $cursor): array
    {
        $times = $this->times($cursor);
        $direct = $this->direct->of($cursor->year, $this->plan->frequency === Plan::MONTHLY ? $cursor->month : null);
        $days = $direct ?? $this->days($cursor);
        $matched = $direct ?? array_values(array_filter($days, $this->matcher->matches(...)));
        $walls = [];

        foreach ($matched as $day) {
            foreach ($times as $time) {
                $walls[] = $day * Civil::DAY + $time;
            }
        }

        if ($this->plan->setPositions !== []) {
            $walls = $this->positions($walls);
        }

        return [$walls, count($matched) !== count($days), count($days) + count($walls)];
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
                $picked[$walls[$index]] = true;
            }
        }

        $chosen = array_keys($picked);
        sort($chosen);

        return $chosen;
    }

    private function nearYear(Cursor $first, int $targetWall): Cursor
    {
        $year = $first->year + $this->steps(Civil::parts($targetWall)[0] - $first->year);

        return new Cursor(year: $year, month: $first->month, day: 0, hour: 0, minute: 0, second: 0);
    }

    private function nearMonth(Cursor $first, int $targetWall): Cursor
    {
        [$year, $month] = Civil::parts($targetWall);
        $index = $first->year * 12 + $first->month - 1;
        $index += $this->steps($year * 12 + $month - 1 - $index);

        return new Cursor(year: intdiv($index, 12), month: $index % 12 + 1, day: 0, hour: 0, minute: 0, second: 0);
    }

    private function nearWeek(Cursor $first, int $targetDay): Cursor
    {
        $weekStart = $first->day - $this->stepper->sinceWeekStart($first->day);
        $span = 7 * $this->plan->interval;

        if ($targetDay < $weekStart + $span) {
            return $first;
        }

        return $first->on($weekStart + intdiv($targetDay - $weekStart, $span) * $span, 0);
    }

    /** HOURLY, MINUTELY and SECONDLY: the lattice in units of an hour, a minute or a second. */
    private function nearTime(int $startWall, int $targetWall): Cursor
    {
        $unit = [Plan::HOURLY => 3600, Plan::MINUTELY => 60][$this->plan->frequency] ?? 1;
        $base = self::floorDiv($startWall, $unit);
        $index = $base + $this->steps(self::floorDiv($targetWall, $unit) - $base);
        $wall = $index * $unit + ($startWall - $base * $unit);

        return Cursor::at($wall);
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

    private static function floorDiv(int $value, int $unit): int
    {
        return intdiv($value - ((($value % $unit) + $unit) % $unit), $unit);
    }
}
