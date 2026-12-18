<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidPeriodException ────────────────────────────────
// A period, a duration, a date or a time that does not exist, or ends
// before it starts.
// ─────────────────────────────────────────────────────────────────────

/**
 * A period, a duration, a date or a time that does not exist, or ends
 * before it starts.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Validation, code 4940 (CalendarCode::InvalidPeriod).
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
 * Example: `new Duration(days: -1)` throws durationOutOfRange().
 * `Duration::parse('1 hour')` throws notDuration(). `new Period($friday,
 * $monday)` throws endsBeforeStart(). `new Occurrence($event, $end,
 * $start)` throws occurrenceEndsBeforeStart(). `Moment::date(2026, 2, 30)`
 * throws notADate(). `Moment::parse('2026-01-01')` throws notMomentText().
 * `Moment::parse('20260101T250000')` throws notTimeOfDay(). a moment in
 * the year 10000 throws yearOutOfRange().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.3.9
 *
 * @api
 */
final class InvalidPeriodException extends ValidationException implements InvalidValueException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::InvalidPeriod, message: $message);
    }

    public static function durationOutOfRange(): self
    {
        return new self('The period is not valid: a duration counts from 0 to 999999 days and from 0 to 999999999 seconds.');
    }

    public static function notDuration(): self
    {
        return new self('The period is not valid: the text is not a duration of RFC 5545 §3.3.6.');
    }

    public static function endsBeforeStart(): self
    {
        return new self('The period is not valid: it ends before it starts.');
    }

    public static function occurrenceEndsBeforeStart(): self
    {
        return new self('The period is not valid: an occurrence ends before it starts.');
    }

    public static function notADate(): self
    {
        return new self('The period is not valid: the year, the month and the day name no date of the calendar.');
    }

    public static function notMomentText(): self
    {
        return new self('The period is not valid: the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5).');
    }

    public static function notTimeOfDay(): self
    {
        return new self('The period is not valid: the text names no time of day.');
    }

    public static function yearOutOfRange(): self
    {
        return new self('The period is not valid: times run from the year 1 to the year 9999.');
    }
}
