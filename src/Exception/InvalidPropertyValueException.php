<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;
use Throwable;

// ── Exception: InvalidPropertyValueException ─────────────────────────
// A property whose value breaks the value type RFC 5545 gives it.
// ─────────────────────────────────────────────────────────────────────

/**
 * A property whose value breaks the value type RFC 5545 gives it.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4910
 * (CalendarCode::InvalidPropertyValue). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * StreamRejectedException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and the limits of the package, never a value the stream or the
 * caller gave: what varies is typed data on the failure (E-047).
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example: SEQUENCE:one throws notInteger('SEQUENCE'). TZOFFSETTO:+25:00
 * throws notUtcOffset('TZOFFSETTO'). DURATION:-PT1H throws
 * notDuration('DURATION', $refusal), the refusal of Duration::parse()
 * chained. DTSTART:20260101,20260102 throws notOneMoment('DTSTART').
 * DTSTART;VALUE=TEXT:x throws notMomentType('DTSTART'). DTSTART:2026-01-01
 * throws notMomentText('DTSTART', $refusal), the refusal of
 * Moment::parse() chained. DTSTART;VALUE=DATE:20260101T090000 throws
 * typeMismatch('DTSTART'). STATUS:DONE in a VEVENT throws unknownStatus().
 * TRANSP:CLEAR throws unknownTransparency().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.3
 *
 * @api
 */
final class InvalidPropertyValueException extends ProtocolException implements StreamRejectedException
{
    /** The property whose value breaks the rule. */
    public private(set) string $property = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: CalendarCode::InvalidPropertyValue, message: $message, previous: $previous);
    }

    public static function notInteger(string $property): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: an integer was expected.');
        $failure->property = $property;

        return $failure;
    }

    public static function notUtcOffset(string $property): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: an offset ±HHMM or ±HHMMSS was expected.');
        $failure->property = $property;

        return $failure;
    }

    public static function notDuration(string $property, InvalidValueException $previous): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: a non-negative DURATION was expected.', $previous);
        $failure->property = $property;

        return $failure;
    }

    public static function notOneMoment(string $property): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: one DATE or DATE-TIME was expected.');
        $failure->property = $property;

        return $failure;
    }

    public static function notMomentType(string $property): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: its VALUE parameter is neither DATE nor DATE-TIME.');
        $failure->property = $property;

        return $failure;
    }

    public static function notMomentText(string $property, InvalidValueException $previous): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5).', $previous);
        $failure->property = $property;

        return $failure;
    }

    public static function typeMismatch(string $property): self
    {
        $failure = new self('The value of ' . self::quote($property) . ' is not valid: its VALUE parameter names another type than the text has.');
        $failure->property = $property;

        return $failure;
    }

    public static function unknownStatus(): self
    {
        $failure = new self('The value of "STATUS" is not valid: a VEVENT is TENTATIVE, CONFIRMED or CANCELLED.');
        $failure->property = 'STATUS';

        return $failure;
    }

    public static function unknownTransparency(): self
    {
        $failure = new self('The value of "TRANSP" is not valid: OPAQUE or TRANSPARENT was expected.');
        $failure->property = 'TRANSP';

        return $failure;
    }
}
