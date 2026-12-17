<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Contract;

use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Period;

// ── Contract: EventSource ────────────────────────────────────────────
// Where events come from: a provider's API, a database, a feed.
// ─────────────────────────────────────────────────────────────────────

/**
 * The events a source holds that may have occurrences in a window:
 * recurring events whose rule reaches it and their overrides, single
 * events that meet it. The package reads .ics itself; adapters for
 * Google Calendar, Microsoft Graph or a database implement this contract
 * in packages of their own and hand the events to the Expander.
 *
 * Preconditions: none.
 *
 * Thread-safety: as the implementation declares.
 *
 * Side effects: as the implementation declares (network, database).
 *
 * Example:
 *
 *     $calendar = new Calendar(events: [...$source->events($week)]);
 *
 * References: ADR-001; SPEC-001 §4.
 *
 * @api
 */
interface EventSource
{
    /**
     * @return iterable<Event>
     */
    public function events(Period $window): iterable;
}
