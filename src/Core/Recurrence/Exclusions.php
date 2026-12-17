<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Exclusions ─────────────────────────────────────────────────
// The EXDATE values and overridden recurrence ids of an event.
// ─────────────────────────────────────────────────────────────────────

/**
 * Instances taken out of a recurrence set. A time with a zone takes out
 * the instance at that instant; a floating time the instance at that wall
 * clock; a date every instance that starts on that local date, which is
 * how an all-day exclusion reads on a timed event.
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
     * @param array<int, true> $instants
     * @param array<int, true> $walls
     * @param array<int, true> $days
     */
    private function __construct(
        private array $instants,
        private array $walls,
        private array $days,
    ) {}

    /**
     * @param list<Moment> $moments
     */
    public static function of(array $moments, TimeZone $clock): self
    {
        $sets = [[], [], []];

        foreach ($moments as $moment) {
            match (true) {
                $moment->isDate => $sets[2][$moment->day()] = true,
                $moment->isFloating() => $sets[1][$moment->wall] = true,
                default => $sets[0][$moment->timestamp($clock)] = true,
            };
        }

        return new self(instants: $sets[0], walls: $sets[1], days: $sets[2]);
    }

    public function holds(int $wall, int $instant): bool
    {
        return isset($this->instants[$instant]) || isset($this->walls[$wall]) || isset($this->days[Civil::dayOf($wall)]);
    }
}
