<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: EmptyStreamException ──────────────────────────────────
// An iCalendar stream of no bytes.
// ─────────────────────────────────────────────────────────────────────

/**
 * An iCalendar stream of no bytes.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4900 (CalendarCode::EmptyStream). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements StreamRejectedException, so a catch of that name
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
 * use KaririCode\Calendar\Exception\CalendarCode;
 * use KaririCode\Calendar\Exception\EmptyStreamException;
 *
 * try {
 *     new IcsReader()->read('');
 * } catch (EmptyStreamException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::EmptyStream);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.4
 *
 * @api
 */
final class EmptyStreamException extends ProtocolException implements StreamRejectedException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::EmptyStream, message: $message);
    }

    public static function noContent(): self
    {
        return new self('The iCalendar stream is empty.');
    }
}
