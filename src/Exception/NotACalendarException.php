<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: NotACalendarException ─────────────────────────────────
// A stream that is not one VCALENDAR object.
// ─────────────────────────────────────────────────────────────────────

/**
 * A stream that is not one VCALENDAR object.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4913 (CalendarCode::NotACalendar). Its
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
 * use KaririCode\Calendar\Exception\NotACalendarException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VEVENT',
 *     'UID:a@example.com',
 *     'END:VEVENT',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);
 * } catch (NotACalendarException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::NotACalendar);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.4
 *
 * @api
 */
final class NotACalendarException extends ProtocolException implements StreamRejectedException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::NotACalendar, message: $message);
    }

    public static function noContentLine(): self
    {
        return new self('The stream is not one VCALENDAR object: it holds no content line.');
    }

    public static function contentAfterEnd(): self
    {
        return new self('The stream is not one VCALENDAR object: content follows the END of its first component.');
    }

    public static function otherRoot(): self
    {
        return new self('The stream is not one VCALENDAR object: its first component is another.');
    }
}
