<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use KaririCode\Calendar\Exception\InvalidValueException;

// ── ValueObject: Occurrence ──────────────────────────────────────────
// One instance of an event, placed on the time line.
// ─────────────────────────────────────────────────────────────────────

/**
 * Where one instance of an event starts and ends. The event is the one
 * that produced it: the recurring event, or the override that replaced
 * this instance. The recurrence id is the start the rule gave the
 * instance before any override moved it; a single event has none.
 *
 * Preconditions: the end does not come before the start.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     foreach ($expander->occurrences($calendar, $week) as $occurrence) {
 *         echo $occurrence->start->format('D H:i'), ' ', $occurrence->event->summary, "\n";
 *     }
 *
 * References: ADR-002; RFC 5545 §3.8.4.4, §3.8.5.3.
 *
 * @api
 */
final readonly class Occurrence
{
    public function __construct(
        public Event $event,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public ?Moment $recurrenceId = null,
    ) {
        if ($end < $start) {
            throw InvalidValueException::invalidPeriod('an occurrence ends before it starts');
        }
    }

    public function period(): Period
    {
        return new Period($this->start, $this->end);
    }

    /** True when the instance takes time on a free/busy view: opaque, not cancelled and longer than an instant. */
    public function isBusy(): bool
    {
        return $this->event->isBusy() && $this->end > $this->start;
    }
}
