<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Enum;

// ── Enum: EventStatus ────────────────────────────────────────────────
// The STATUS of an event.
// ─────────────────────────────────────────────────────────────────────

/**
 * Whether an event is tentative, confirmed or cancelled (RFC 5545
 * §3.8.1.11). A cancelled event or occurrence never makes time busy.
 *
 * Backed (ARFA 1.3 E-003): the value is the token that names the status in
 * iCalendar text, read and written as it is.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Enum\EventStatus;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 *
 * $start = Moment::parse('20261221T130000Z');
 * $event = new Event('a@example.com', $start, status: EventStatus::Cancelled);
 *
 * assert(EventStatus::from('CANCELLED') === $event->status && !$event->isBusy());
 * ```
 *
 * References: ADR-004; RFC 5545 §3.8.1.11.
 *
 * @api
 */
enum EventStatus: string
{
    case Tentative = 'TENTATIVE';
    case Confirmed = 'CONFIRMED';
    case Cancelled = 'CANCELLED';
}
