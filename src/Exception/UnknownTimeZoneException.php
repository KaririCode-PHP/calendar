<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: UnknownTimeZoneException ──────────────────────────────
// A time zone that neither the IANA database nor the stream defines, or
// a fixed or defined offset beyond a day.
// ─────────────────────────────────────────────────────────────────────

/**
 * A time zone that neither the IANA database nor the stream defines, or a
 * fixed or defined offset beyond a day.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Validation, code 4941 (CalendarCode::UnknownTimeZone).
 * Its private constructor fixes the code; each named constructor states
 * one rule. It implements InvalidValueException, so a catch of that name
 * takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and the limits of the package, never a value the stream or the
 * caller gave: what varies is typed data on the failure (E-047).
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example: `TimeZone::named('Mars/Olympus')` throws
 * notInDatabase('Mars/Olympus'). `TimeZone::fixed(90000)` throws
 * offsetOutOfRange(90000). a TZID in ISO-8859-1 with an accented letter
 * throws idNotUtf8(). a VTIMEZONE with TZOFFSETTO:+2500 throws
 * definedOffsetOutOfRange('Custom/Zone').
 * `TimeZone::defined('Custom/Zone', 0, [[200, 3600], [100, 0]])` throws
 * transitionsOutOfOrder('Custom/Zone').
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.iana.org/time-zones
 *
 * @api
 */
final class UnknownTimeZoneException extends ValidationException implements InvalidValueException
{
    /** The id of the time zone as given; empty for idNotUtf8() and offsetOutOfRange(). */
    public private(set) string $timeZone = '';

    /** The offset east of UTC, in seconds, for offsetOutOfRange(). */
    public private(set) ?int $offset = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::UnknownTimeZone, message: $message);
    }

    public static function notInDatabase(string $timeZone): self
    {
        $failure = new self('The time zone is neither in the IANA database nor defined by the stream.');
        $failure->timeZone = $timeZone;

        return $failure;
    }

    public static function offsetOutOfRange(int $offset): self
    {
        $failure = new self('A fixed time zone is at most 23:59:59 east or west of UTC.');
        $failure->offset = $offset;

        return $failure;
    }

    public static function idNotUtf8(): self
    {
        return new self('The id of a time zone the stream defines is not UTF-8.');
    }

    public static function definedOffsetOutOfRange(string $timeZone): self
    {
        $failure = new self('A time zone the stream defines has an offset beyond 23:59:59 east or west of UTC.');
        $failure->timeZone = $timeZone;

        return $failure;
    }

    public static function transitionsOutOfOrder(string $timeZone): self
    {
        $failure = new self('A time zone the stream defines lists its transitions out of order.');
        $failure->timeZone = $timeZone;

        return $failure;
    }
}
