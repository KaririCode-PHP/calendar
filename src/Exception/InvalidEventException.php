<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidEventException ─────────────────────────────────
// An event, or a calendar of events, that breaks a rule of RFC 5545
// §3.6.1.
// ─────────────────────────────────────────────────────────────────────

/**
 * An event, or a calendar of events, that breaks a rule of RFC 5545
 * §3.6.1.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Validation, code 4942 (CalendarCode::InvalidEvent). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements InvalidValueException, so a catch of that name takes
 * it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and the limits of the package, never a value the stream or the
 * caller gave: what varies is typed data on the failure (E-047).
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example: `new Calendar([], '')` throws productIdNotText(). two events
 * with the UID a@example.com throw sharedUid('a@example.com'). two
 * overrides of one recurrence throw sharedRecurrence('a@example.com').
 * `new Event('', $start)` throws uidNotText(). a SUMMARY in ISO-8859-1
 * throws textNotUtf8(). `new Event('a', $start, sequence: -1)` throws
 * negativeSequence(). an event with both DTEND and DURATION throws
 * endAndDuration(). an all-day event of PT12H throws allDayPartOfDay(). a
 * DTEND date after a DTSTART time throws endOfAnotherKind(). DTEND an hour
 * before DTSTART throws endBeforeStart(). an RDATE date on an event that
 * starts at a time throws additionOfAnotherKind(). an EXDATE time on an
 * all-day event throws allDayExcludesTimes().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.6.1
 *
 * @api
 */
final class InvalidEventException extends ValidationException implements InvalidValueException
{
    /** The UID two events share, for sharedUid() and sharedRecurrence(). */
    public private(set) ?string $uid = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::InvalidEvent, message: $message);
    }

    public static function productIdNotText(): self
    {
        return new self('The event is not valid: PRODID is UTF-8 text without control characters.');
    }

    public static function sharedUid(string $uid): self
    {
        $failure = new self('The event is not valid: two events share a UID.');
        $failure->uid = $uid;

        return $failure;
    }

    public static function sharedRecurrence(string $uid): self
    {
        $failure = new self('The event is not valid: two events share a UID and a recurrence id.');
        $failure->uid = $uid;

        return $failure;
    }

    public static function uidNotText(): self
    {
        return new self('The event is not valid: the UID is UTF-8 text of 1 to 1024 characters without control characters.');
    }

    public static function textNotUtf8(): self
    {
        return new self('The event is not valid: SUMMARY, DESCRIPTION and LOCATION are UTF-8 text.');
    }

    public static function negativeSequence(): self
    {
        return new self('The event is not valid: SEQUENCE is not negative.');
    }

    public static function endAndDuration(): self
    {
        return new self('The event is not valid: DTEND and DURATION exclude each other.');
    }

    public static function allDayPartOfDay(): self
    {
        return new self('The event is not valid: an all-day event lasts whole days.');
    }

    public static function endOfAnotherKind(): self
    {
        return new self('The event is not valid: DTEND and DTSTART are both dates, both floating times or both times with a zone.');
    }

    public static function endBeforeStart(): self
    {
        return new self('The event is not valid: DTEND comes before DTSTART.');
    }

    public static function additionOfAnotherKind(): self
    {
        return new self('The event is not valid: RDATE and DTSTART are both dates or both times.');
    }

    public static function allDayExcludesTimes(): self
    {
        return new self('The event is not valid: an all-day event excludes dates, not times.');
    }
}
