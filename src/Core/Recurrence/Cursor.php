<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

// ── Core: Cursor ─────────────────────────────────────────────────────
// Where the walk of a rule stands: the period it is in.
// ─────────────────────────────────────────────────────────────────────

/**
 * The position of the walk. A YEARLY walk reads the year, a MONTHLY one
 * the year and the month, the others the day as days since 1970-01-01;
 * HOURLY, MINUTELY and SECONDLY read the time of day as well. The fields
 * a frequency does not read keep the values they had at the start.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $cursor = Cursor::at($startWall);
 *
 * References: ADR-002.
 *
 * @internal
 */
final readonly class Cursor
{
    public function __construct(
        public int $year,
        public int $month,
        public int $day,
        public int $hour,
        public int $minute,
        public int $second,
    ) {}

    public static function at(int $wall): self
    {
        [$year, $month, , $hour, $minute, $second] = Civil::parts($wall);

        return new self(year: $year, month: $month, day: Civil::dayOf($wall), hour: $hour, minute: $minute, second: $second);
    }

    /** The same position in another year. */
    public function inYear(int $year): self
    {
        return new self(year: $year, month: $this->month, day: $this->day, hour: $this->hour, minute: $this->minute, second: $this->second);
    }

    /** The same position in another month, counted as year × 12 + month - 1. */
    public function inMonth(int $index): self
    {
        return new self(year: intdiv($index, 12), month: $index % 12 + 1, day: $this->day, hour: $this->hour, minute: $this->minute, second: $this->second);
    }

    /** The same time of day on another day. */
    public function onDay(int $day): self
    {
        return new self(year: $this->year, month: $this->month, day: $day, hour: $this->hour, minute: $this->minute, second: $this->second);
    }

    /** Another day and hour, minute and second. */
    public function moved(int $day, int $hour, int $minute, int $second): self
    {
        return new self(year: $this->year, month: $this->month, day: $day, hour: $hour, minute: $minute, second: $second);
    }
}
