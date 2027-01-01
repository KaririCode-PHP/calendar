<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: Stepper ────────────────────────────────────────────────────
// From one period of a rule to the next.
// ─────────────────────────────────────────────────────────────────────

/**
 * Moves the cursor INTERVAL periods ahead, for the frequencies whose
 * periods are days or longer. TimeWalk moves through hours, minutes and
 * seconds.
 *
 * Preconditions: a plan that is not empty, of a frequency from YEARLY to
 * DAILY.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $cursor = (new Stepper($plan))->next($cursor);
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

    /** The next cursor, null past the year 9999. */
    public function next(Cursor $cursor): ?Cursor
    {
        $next = match ($this->plan->frequency) {
            Plan::YEARLY => $cursor->inYear($cursor->year + $this->plan->interval),
            Plan::MONTHLY => $cursor->inMonth($cursor->year * 12 + $cursor->month - 1 + $this->plan->interval),
            Plan::WEEKLY => $cursor->onDay($cursor->day - $this->sinceWeekStart($cursor->day) + 7 * $this->plan->interval),
            default => $cursor->onDay($cursor->day + $this->plan->interval),
        };

        return $next->year > 9999 || $next->day > self::LAST_DAY ? null : $next;
    }

    /** Days from the WKST day on or before $day. */
    public function sinceWeekStart(int $day): int
    {
        return (Civil::weekday($day) - $this->plan->weekStart + 7) % 7;
    }
}
