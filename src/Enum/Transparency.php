<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Enum;

// ── Enum: Transparency ───────────────────────────────────────────────
// The TRANSP of an event.
// ─────────────────────────────────────────────────────────────────────

/**
 * Whether an event takes time on the calendar (OPAQUE, the default) or
 * not (TRANSPARENT), for free/busy (RFC 5545 §3.8.2.7).
 *
 * Backed (ARFA 1.3 E-003): the value is the token that names the
 * transparency in iCalendar text, read and written as it is.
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
 * use KaririCode\Calendar\Enum\Transparency;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 *
 * $reminder = new Event(
 *     'payday@example.com',
 *     Moment::date(2026, 12, 30),
 *     transparency: Transparency::Transparent,
 * );
 *
 * assert(!$reminder->isBusy() && $reminder->transparency->value === 'TRANSPARENT');
 * ```
 *
 * References: ADR-004; RFC 5545 §3.8.2.7.
 *
 * @api
 */
enum Transparency: string
{
    case Opaque = 'OPAQUE';
    case Transparent = 'TRANSPARENT';
}
