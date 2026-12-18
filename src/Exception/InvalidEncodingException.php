<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: InvalidEncodingException ──────────────────────────────
// An iCalendar stream that is not UTF-8, or that holds a NUL byte.
// ─────────────────────────────────────────────────────────────────────

/**
 * An iCalendar stream that is not UTF-8, or that holds a NUL byte.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4902 (CalendarCode::InvalidEncoding).
 * Its private constructor fixes the code; each named constructor states
 * one rule. It implements StreamRejectedException, so a catch of that name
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
 * Example: a stream in ISO-8859-1 with an accented letter throws
 * notUtf8(). a stream with a NUL byte throws holdsNul().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.1.4
 *
 * @api
 */
final class InvalidEncodingException extends ProtocolException implements StreamRejectedException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::InvalidEncoding, message: $message);
    }

    public static function notUtf8(): self
    {
        return new self('The iCalendar stream must be UTF-8 (RFC 5545 §3.1.4).');
    }

    public static function holdsNul(): self
    {
        return new self('The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).');
    }
}
