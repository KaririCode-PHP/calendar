<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use KaririCode\Calendar\Exception\InvalidPeriodException;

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
 * ```php
 * use KaririCode\Calendar\Core\Expander;
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\Period;
 *
 * $review = new Event('review@example.com', Moment::parse('20261221T100000Z'),
 *     duration: Duration::parse('PT1H'));
 * $morning = new Period(
 *     new DateTimeImmutable('2026-12-21T09:00:00Z'),
 *     new DateTimeImmutable('2026-12-21T12:00:00Z'),
 * );
 * [$occurrence] = new Expander()->expand($review, $morning);
 *
 * assert($occurrence->start->format('D H:i') === 'Mon 10:00' && $occurrence->isBusy());
 * assert($occurrence->period()->seconds() === 3600);
 * ```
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
            throw InvalidPeriodException::occurrenceEndsBeforeStart();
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
