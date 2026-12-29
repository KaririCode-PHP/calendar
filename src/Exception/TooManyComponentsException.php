<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: TooManyComponentsException ────────────────────────────
// An iCalendar stream with more components than the limit of
// CalendarLimits::$maxComponents.
// ─────────────────────────────────────────────────────────────────────

/**
 * An iCalendar stream with more components than the limit of
 * CalendarLimits::$maxComponents.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4906 (CalendarCode::TooManyComponents).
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
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\TooManyComponentsException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'BEGIN:VEVENT',
 *     'UID:review@example.com',
 *     'DTSTAMP:20261201T000000Z',
 *     'DTSTART:20261221T130000Z',
 *     'END:VEVENT',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader(new CalendarLimits(maxComponents: 1))->read($ics);
 * } catch (TooManyComponentsException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->limit === 1);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.4
 *
 * @api
 */
final class TooManyComponentsException extends ProtocolException implements StreamRejectedException
{
    /** The most components a stream may hold. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::TooManyComponents, message: $message);
    }

    public static function beyond(int $limit): self
    {
        $failure = new self("The iCalendar stream holds more than {$limit} components.");
        $failure->limit = $limit;

        return $failure;
    }
}
