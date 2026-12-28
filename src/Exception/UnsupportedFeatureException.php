<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: UnsupportedFeatureException ───────────────────────────
// A part of RFC 5545 the package does not read: PERIOD values, a
// calendar scale other than GREGORIAN, EXRULE, a RECURRENCE-ID with
// RANGE.
// ─────────────────────────────────────────────────────────────────────

/**
 * A part of RFC 5545 the package does not read: PERIOD values, a calendar
 * scale other than GREGORIAN, EXRULE, a RECURRENCE-ID with RANGE.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4912 (CalendarCode::UnsupportedFeature).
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
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\UnsupportedFeatureException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'CALSCALE:CHINESE',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);
 * } catch (UnsupportedFeatureException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->scale === 'CHINESE');
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.8.5
 *
 * @api
 */
final class UnsupportedFeatureException extends ProtocolException implements StreamRejectedException
{
    /** The property of the PERIOD values; null for the other rules. */
    public private(set) ?string $property = null;

    /** The CALSCALE the stream declares; null for the other rules. */
    public private(set) ?string $scale = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::UnsupportedFeature, message: $message);
    }

    public static function periodValues(string $property): self
    {
        $failure = new self('The stream uses ' . self::quote($property) . ' values of type PERIOD, which the package does not read.');
        $failure->property = $property;

        return $failure;
    }

    public static function calendarScale(string $scale): self
    {
        $failure = new self('The stream uses a CALSCALE other than GREGORIAN, which the package does not read.');
        $failure->scale = $scale;

        return $failure;
    }

    public static function exrule(): self
    {
        return new self('The stream uses EXRULE, which RFC 5545 deprecates and the package does not read.');
    }

    public static function rangedRecurrenceId(): self
    {
        return new self('The stream uses RECURRENCE-ID with RANGE, which the package does not read.');
    }
}
