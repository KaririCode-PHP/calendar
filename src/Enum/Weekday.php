<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Enum;

// ── Enum: Weekday ────────────────────────────────────────────────────
// A day of the week, as BYDAY and WKST name it.
// ─────────────────────────────────────────────────────────────────────

/**
 * The seven days of the week by their two-letter iCalendar names. The
 * index counts from Monday, as ISO 8601 and the WKST default do.
 *
 * Backed (ARFA 1.3 E-003): the value is the token that names the weekday
 * in iCalendar text, read and written as it is.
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
 * use KaririCode\Calendar\Enum\Weekday;
 *
 * assert(Weekday::from('SU')->index() === 6);
 * assert(Weekday::ofIndex(7) === Weekday::Monday);
 * ```
 *
 * References: ADR-002; RFC 5545 §3.3.10.
 *
 * @api
 */
enum Weekday: string
{
    case Monday = 'MO';
    case Tuesday = 'TU';
    case Wednesday = 'WE';
    case Thursday = 'TH';
    case Friday = 'FR';
    case Saturday = 'SA';
    case Sunday = 'SU';

    /** 0 for Monday up to 6 for Sunday. */
    public function index(): int
    {
        return match ($this) {
            self::Monday => 0,
            self::Tuesday => 1,
            self::Wednesday => 2,
            self::Thursday => 3,
            self::Friday => 4,
            self::Saturday => 5,
            self::Sunday => 6,
        };
    }

    /** The day of the index: 0 is Monday. */
    public static function ofIndex(int $index): self
    {
        return self::cases()[(($index % 7) + 7) % 7];
    }
}
