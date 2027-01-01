<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use Generator;

// ── Core: TimeWalk ───────────────────────────────────────────────────
// The walk of an HOURLY, MINUTELY or SECONDLY rule, on whole numbers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Walks a rule whose periods are hours, minutes or seconds. It can have a
 * period for every second of its window, so a period is one integer here:
 * the hours, minutes or seconds since 1970. The day parts are asked once
 * for each day, the times of a period are the same in each one, and an hour
 * or a minute that the rule leaves out is crossed at once. Each move still
 * pays its step, as in the other walks.
 *
 * Preconditions: a plan of one of the three frequencies that reaches a
 * time.
 *
 * Thread-safety: immutable.
 *
 * Side effects: the walk spends its steps from the budget.
 *
 * Example:
 *
 *     $walk = new TimeWalk($plan, new DayMatcher($plan));
 *     foreach ($walk->walls(cursor: $cursor, startWall: $start, endWall: $end, budget: $budget) as $wall) { … }
 *
 * References: ADR-002; RFC 5545 §3.3.10.
 *
 * @internal
 */
final readonly class TimeWalk
{
    /** The seconds of a period. */
    private int $unit;

    /** The periods of a day. */
    private int $perDay;

    /** The moves after which the walk is at the same time of the day again. */
    private int $cycle;

    /** @var array<int, int> the hours of the rule as keys; none for every hour */
    private array $hours;

    /** @var array<int, int> */
    private array $minutes;

    /** @var array<int, int> */
    private array $seconds;

    /** @var list<int> the times of a period, in seconds from its start */
    private array $times;

    public function __construct(
        private Plan $plan,
        private DayMatcher $matcher,
    ) {
        $frequency = $plan->frequency;
        $this->unit = [Plan::HOURLY => 3600, Plan::MINUTELY => 60][$frequency] ?? 1;
        $this->perDay = intdiv(Civil::DAY, $this->unit);
        $this->cycle = intdiv($this->perDay, Plan::gcd($plan->interval, $this->perDay));
        $this->hours = array_flip($plan->hours);
        $this->minutes = $frequency === Plan::HOURLY ? [] : array_flip($plan->minutes);
        $this->seconds = $frequency === Plan::SECONDLY ? array_flip($plan->seconds) : [];
        $this->times = self::chosen(Plan::times(
            hours: [0],
            minutes: $frequency === Plan::HOURLY ? $plan->minutes : [0],
            seconds: $frequency === Plan::SECONDLY ? [0] : $plan->seconds,
        ), $plan->setPositions);
    }

    /**
     * @return Generator<int, int, mixed, void>
     */
    public function walls(Cursor $cursor, int $startWall, int $endWall, Budget $budget): Generator
    {
        $day = $cursor->day;
        $period = $day * $this->perDay + intdiv($cursor->hour * 3600 + $cursor->minute * 60 + $cursor->second, $this->unit);
        $matches = $this->matcher->matches($day);
        $isAllowed = $this->blocked($period - $day * $this->perDay) === 0; // DTSTART can lie outside the time parts; no later period does

        while ($day <= Stepper::LAST_DAY && $day * Civil::DAY <= $endWall) {
            foreach ($this->times($matches && $isAllowed, $budget) as $time) {
                $wall = $period * $this->unit + $time;

                if ($wall > $endWall) {
                    return;
                }

                if ($wall >= $startWall) {
                    yield $wall;
                }
            }

            $next = $this->next(period: $period, day: $day, matches: $matches, budget: $budget);

            if ($next === null) {
                return;
            }

            [$period, $isAllowed, $last] = [$next, true, $day];
            $day += intdiv($period - $day * $this->perDay, $this->perDay);
            $matches = $day === $last ? $matches : $this->matcher->matches($day);
        }
    }

    /**
     * The times of a period, paid for: one step for the period and one for each time, or for each position of BYSETPOS.
     *
     * @return list<int>
     */
    private function times(bool $holds, Budget $budget): array
    {
        $times = $holds ? $this->times : [];
        $budget->spend(1 + count($this->plan->setPositions === [] ? $times : $this->plan->setPositions));

        return $times;
    }

    /**
     * The next period that the time parts allow, or null when the walk comes
     * round without one. Each move pays its step; the rest of a day that the
     * rule leaves out is crossed in one.
     */
    private function next(int $period, int $day, bool $matches, Budget $budget): ?int
    {
        $interval = $this->plan->interval;
        $from = $matches ? $period : $this->lastOfDay($period, $day);
        $ofDay = $from - $day * $this->perDay;
        $moves = 1;

        while ($moves <= $this->cycle && ($blocked = $this->blocked(($ofDay + $moves * $interval) % $this->perDay)) > 0) {
            $moves += intdiv($blocked + $interval - 1, $interval);
        }

        $budget->spend(min($moves, $this->cycle));

        return $moves > $this->cycle ? null : $from + $moves * $interval;
    }

    /** The last period of a day that the walk can reach from $period. */
    private function lastOfDay(int $period, int $day): int
    {
        $left = ($day + 1) * $this->perDay - 1 - $period;

        return $period + $left - $left % $this->plan->interval;
    }

    /** 0 for a period of the day that the time parts allow; otherwise the periods until the part that refuses it changes. */
    private function blocked(int $ofDay): int
    {
        $second = $ofDay * $this->unit;

        return match (true) {
            $this->hours !== [] && !isset($this->hours[intdiv($second, 3600)]) => intdiv(3600 - $second % 3600, $this->unit),
            $this->minutes !== [] && !isset($this->minutes[intdiv($second % 3600, 60)]) => intdiv(60 - $second % 60, $this->unit),
            $this->seconds !== [] && !isset($this->seconds[$second % 60]) => 1,
            default => 0,
        };
    }

    /**
     * The times that BYSETPOS names, ascending, or all without it.
     *
     * @param list<int> $times
     * @param list<int> $positions
     *
     * @return list<int>
     */
    private static function chosen(array $times, array $positions): array
    {
        if ($positions === []) {
            return $times;
        }

        $chosen = [];

        foreach ($positions as $position) {
            $index = $position > 0 ? $position - 1 : count($times) + $position;

            if (isset($times[$index])) {
                $chosen[$index] = $times[$index];
            }
        }

        sort($chosen);

        return $chosen;
    }
}
