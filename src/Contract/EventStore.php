<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Contract;

use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;

// ── Contract: EventStore ─────────────────────────────────────────────
// Where events are kept and changed.
// ─────────────────────────────────────────────────────────────────────

/**
 * Saves and removes events: an event replaces the one with its UID and
 * recurrence id; remove() takes out a recurring event with its overrides,
 * or one override when the recurrence id is given. Implementations for a
 * provider or a database live in packages of their own.
 *
 * Preconditions: none.
 *
 * Thread-safety: as the implementation declares.
 *
 * Side effects: writes to the store.
 *
 * Example:
 *
 *     $store->save($standup);
 *     $store->remove('standup@example.com');
 *
 * References: ADR-001; SPEC-001 §4.
 *
 * @api
 */
interface EventStore
{
    public function save(Event $event): void;

    public function remove(string $uid, ?Moment $recurrenceId = null): void;
}
