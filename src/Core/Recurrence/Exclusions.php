<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Exclusions ─────────────────────────────────────────────────
// The EXDATE values and overridden recurrence ids of an event.
// ─────────────────────────────────────────────────────────────────────

/**
 * Instances taken out of a recurrence set. A time takes out the instance
 * at its instant, a floating one read on the event's clock; a date takes
 * out every instance that starts on that local date, which is how an
 * all-day exclusion reads on a timed event.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Exclusions::of($event->exclusions, $clock)->holds($wall, $instant);
 *
 * References: ADR-002; RFC 5545 §3.8.5.1, §3.8.4.4.
 *
 * @internal
 */
final readonly class Exclusions
{
    /**
     * @param array<int, int> $instants keyed by instant
     * @param array<int, int> $days keyed by day
     */
    private function __construct(
        private array $instants,
        private array $days,
    ) {}

    /**
     * @param list<Moment> $moments
     */
    public static function of(array $moments, TimeZone $clock): self
    {
        $dates = array_filter($moments, static fn(Moment $moment): bool => $moment->isDate);
        $times = array_filter($moments, static fn(Moment $moment): bool => !$moment->isDate);

        return new self(
            instants: array_flip(array_map(static fn(Moment $moment): int => $moment->timestamp($clock), $times)),
            days: array_flip(array_map(static fn(Moment $moment): int => $moment->day(), $dates)),
        );
    }

    public function holds(int $wall, int $instant): bool
    {
        return isset($this->instants[$instant]) || isset($this->days[Civil::dayOf($wall)]);
    }
}
