<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidValueException ─────────────────────────────────
// An event, a period, a rule or a request out of its rules.
// ─────────────────────────────────────────────────────────────────────

/**
 * A value built by the application, or read from a stream, breaks a rule
 * of RFC 5545 or of the package: a recurrence rule with parts its frequency
 * does not allow, a period that ends before it starts, an unknown time
 * zone, an event without UID, a slot of no length.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw InvalidValueException::invalidRule('COUNT and UNTIL exclude each other');
 *
 * References: ADR-002; ADR-006; RFC 5545 §3.3.10, §3.6.1.
 *
 * @api
 */
final class InvalidValueException extends ValidationException implements CalendarException
{
    private function __construct(CalendarCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidRule(string $reason): self
    {
        return new self(CalendarCode::InvalidRule, "The recurrence rule is not valid: {$reason}.");
    }

    public static function invalidPeriod(string $reason): self
    {
        return new self(CalendarCode::InvalidPeriod, "The period is not valid: {$reason}.");
    }

    public static function unknownTimeZone(string $id): self
    {
        return new self(CalendarCode::UnknownTimeZone, 'The time zone ' . self::quote($id) . ' is neither in the IANA database nor defined by the stream.');
    }

    public static function invalidEvent(string $reason): self
    {
        return new self(CalendarCode::InvalidEvent, "The event is not valid: {$reason}.");
    }

    public static function invalidRequest(string $reason): self
    {
        return new self(CalendarCode::InvalidRequest, "The scheduling request is not valid: {$reason}.");
    }
}
