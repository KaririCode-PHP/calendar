<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Length ─────────────────────────────────────────────────────
// How long each occurrence of an event lasts.
// ─────────────────────────────────────────────────────────────────────

/**
 * The length an event gives each of its occurrences (RFC 5545 §3.8.5.3):
 * the exact time between DTSTART and DTEND, which every instance keeps;
 * or a duration whose days are nominal, so an instance ends at the same
 * wall-clock time days later whatever the clocks did in between. An
 * all-day event counts days; without DTEND or DURATION it lasts one day,
 * and a timed event none (RFC 5545 §3.6.1).
 *
 * Preconditions: a valid event.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $end = Length::of($event)->end($wall, $instant, $clock);
 *
 * References: ADR-002; RFC 5545 §3.6.1, §3.8.5.3.
 *
 * @internal
 */
final readonly class Length
{
    private function __construct(
        private ?int $exact,
        private int $days,
        private int $seconds,
    ) {}

    public static function of(Event $event): self
    {
        $start = $event->start;
        $end = $event->end;

        return match (true) {
            $end !== null && $start->isDate => new self(exact: null, days: $end->day() - $start->day(), seconds: 0),
            $end !== null && $start->isFloating() => new self(exact: $end->wall - $start->wall, days: 0, seconds: 0),
            $end !== null => new self(exact: $end->timestamp() - $start->timestamp(), days: 0, seconds: 0),
            $event->duration !== null => new self(exact: null, days: $event->duration->days, seconds: $event->duration->seconds),
            default => new self(exact: $start->isDate ? null : 0, days: $start->isDate ? 1 : 0, seconds: 0),
        };
    }

    /** The end of an instance that starts at this wall time and instant. */
    public function end(int $wall, int $instant, TimeZone $clock): int
    {
        if ($this->exact !== null) {
            return $instant + $this->exact;
        }

        return ($this->days === 0 ? $instant : $clock->lenientInstant($wall + $this->days * Civil::DAY)) + $this->seconds;
    }

    /** An upper bound of the length in seconds, with a day to spare for changes of offset. */
    public function bound(): int
    {
        return ($this->exact ?? $this->days * Civil::DAY + $this->seconds) + Civil::DAY;
    }
}
