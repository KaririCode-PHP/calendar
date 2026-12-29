<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: StreamTooLargeException ───────────────────────────────
// An iCalendar stream larger than the limit of
// CalendarLimits::$maxBytes.
// ─────────────────────────────────────────────────────────────────────

/**
 * An iCalendar stream larger than the limit of CalendarLimits::$maxBytes.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4901 (CalendarCode::StreamTooLarge). Its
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
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\StreamTooLargeException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader(new CalendarLimits(maxBytes: 16))->read($ics);
 * } catch (StreamTooLargeException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->limit === 16);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.1
 *
 * @api
 */
final class StreamTooLargeException extends ProtocolException implements StreamRejectedException
{
    /** The most bytes a stream may take. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::StreamTooLarge, message: $message);
    }

    public static function beyond(int $limit): self
    {
        $failure = new self("The iCalendar stream is larger than {$limit} bytes.");
        $failure->limit = $limit;

        return $failure;
    }
}
