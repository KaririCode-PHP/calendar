<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Bound ──────────────────────────────────────────────────────
// The UNTIL of a rule, compared the way the event's start is read.
// ─────────────────────────────────────────────────────────────────────

/**
 * UNTIL takes the form of DTSTART: a date for a date, a floating time for
 * a floating time, and UTC for a time with a zone (RFC 5545 §3.3.10). A
 * stream that mixes the forms is read leniently: a date bounds the local
 * date of each instance, a floating time its wall clock, and a time with
 * a zone its instant. An instance on the bound is the last one.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $bound = Bound::of($rule->until, $event->start, $clock);
 *     $bound->admits($wall, $instant);
 *
 * References: ADR-002; RFC 5545 §3.3.10 (UNTIL).
 *
 * @internal
 */
final readonly class Bound
{
    private const int NONE = 0;

    private const int DAY = 1;

    private const int WALL = 2;

    private const int INSTANT = 3;

    private function __construct(
        private int $kind,
        private int $value,
        public int $lastWall,
    ) {}

    public static function of(?Moment $until, Moment $start, TimeZone $clock): self
    {
        return match (true) {
            $until === null => new self(kind: self::NONE, value: 0, lastWall: PHP_INT_MAX),
            $start->isDate => new self(kind: self::WALL, value: $until->wall, lastWall: $until->wall),
            $until->isDate => new self(kind: self::DAY, value: $until->day(), lastWall: ($until->day() + 1) * Civil::DAY - 1),
            $until->isFloating() => new self(kind: self::WALL, value: $until->wall, lastWall: $until->wall),
            default => new self(kind: self::INSTANT, value: $until->timestamp(), lastWall: $clock->wall($until->timestamp()) + Civil::DAY),
        };
    }

    public function admits(int $wall, int $instant): bool
    {
        return match ($this->kind) {
            self::NONE => true,
            self::DAY => Civil::dayOf($wall) <= $this->value,
            self::WALL => $wall <= $this->value,
            default => $instant <= $this->value,
        };
    }
}
