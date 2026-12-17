<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

// ── ValueObject: Conflict ────────────────────────────────────────────
// Two busy occurrences that share time.
// ─────────────────────────────────────────────────────────────────────

/**
 * A double booking: two busy occurrences and the time they share. The
 * first starts no later than the second.
 *
 * Preconditions: none; Availability builds conflicts.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     foreach ($availability->conflicts($occurrences) as $conflict) {
 *         echo $conflict->first->event->summary, ' × ', $conflict->second->event->summary, "\n";
 *     }
 *
 * References: ADR-004.
 *
 * @api
 */
final readonly class Conflict
{
    public function __construct(
        public Occurrence $first,
        public Occurrence $second,
        public Period $overlap,
    ) {}
}
