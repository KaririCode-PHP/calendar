<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: DuplicatePropertyException ────────────────────────────
// A component that carries more than once a property RFC 5545 allows
// once.
// ─────────────────────────────────────────────────────────────────────

/**
 * A component that carries more than once a property RFC 5545 allows once.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4909 (CalendarCode::DuplicateProperty).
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
 * Example: a VEVENT with two DTSTART lines throws in('DTSTART', 'VEVENT').
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.6
 *
 * @api
 */
final class DuplicatePropertyException extends ProtocolException implements StreamRejectedException
{
    /** The repeated property. */
    public private(set) string $property = '';

    /** The component that repeats it. */
    public private(set) string $component = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::DuplicateProperty, message: $message);
    }

    public static function in(string $property, string $component): self
    {
        $failure = new self(self::quote($component) . ' carries ' . self::quote($property) . ' more than once.');
        $failure->property = $property;
        $failure->component = $component;

        return $failure;
    }
}
