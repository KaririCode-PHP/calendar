<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;
use Throwable;

// ── Exception: InvalidRuleException ──────────────────────────────────
// A recurrence rule that breaks RFC 5545 §3.3.10.
// ─────────────────────────────────────────────────────────────────────

/**
 * A recurrence rule that breaks RFC 5545 §3.3.10.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Validation, code 4920 (CalendarCode::InvalidRule). Its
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
 * Example: `RecurrenceRule::parse('COUNT=3')` throws frequencyMissing().
 * `RecurrenceRule::parse('FREQ=OFTEN')` throws unknownFrequency().
 * `RecurrenceRule::parse('FREQ=WEEKLY;WKST=XX')` throws
 * unknownWeekStart(). `RecurrenceRule::parse('FREQ=DAILY;COUNT=-1')`
 * throws notPositiveInteger('COUNT'). BYHOUR=24 throws
 * outOfRange('BYHOUR', 0, 23). BYMONTHDAY=0 throws
 * outOfRangeOrZero('BYMONTHDAY', -31, 31).
 * `RecurrenceRule::parse('FREQ=DAILY;COUNT=3;UNTIL=20260101')` throws
 * countWithUntil(). FREQ=WEEKLY;BYDAY=1MO throws ordinalDayFrequency().
 * FREQ=WEEKLY;BYMONTHDAY=1 throws monthDayWeekly().
 * FREQ=MONTHLY;BYYEARDAY=1 throws yearDayFrequency().
 * FREQ=MONTHLY;BYWEEKNO=1 throws weekNoNotYearly().
 * FREQ=MONTHLY;BYSETPOS=1 throws bySetPosAlone(). FREQ=DAILY;;COUNT=2
 * throws notNameValue(2). FREQ=DAILY;COUNT=2;COUNT=3 throws
 * repeatedPart('COUNT'). FREQ=DAILY;EVERY=2 throws unknownPart('EVERY').
 * BYHOUR=nine throws notIntegerList('BYHOUR'). UNTIL=tomorrow throws
 * untilNotMoment($refusal), the refusal of Moment::parse() chained. `new
 * WeekdayNum(Weekday::Monday, 60)` throws ordinalOutOfRange().
 * `WeekdayNum::parse('MONDAY')` throws notWeekdayNum().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.3.10
 *
 * @api
 */
final class InvalidRuleException extends ValidationException implements InvalidValueException
{
    /** The rule part the rule is about, such as BYMONTHDAY; null when it names none. */
    public private(set) ?string $part = null;

    /** The lowest value the rule part takes, for outOfRange() and outOfRangeOrZero(). */
    public private(set) ?int $low = null;

    /** The highest value the rule part takes, for outOfRange() and outOfRangeOrZero(). */
    public private(set) ?int $high = null;

    /** The position of the malformed rule part, from 1, for notNameValue(). */
    public private(set) ?int $position = null;

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: CalendarCode::InvalidRule, message: $message, previous: $previous);
    }

    public static function frequencyMissing(): self
    {
        $failure = new self('The recurrence rule is not valid: FREQ is required.');
        $failure->part = 'FREQ';

        return $failure;
    }

    public static function unknownFrequency(): self
    {
        $failure = new self('The recurrence rule is not valid: FREQ is SECONDLY, MINUTELY, HOURLY, DAILY, WEEKLY, MONTHLY or YEARLY.');
        $failure->part = 'FREQ';

        return $failure;
    }

    public static function unknownWeekStart(): self
    {
        $failure = new self('The recurrence rule is not valid: WKST is MO, TU, WE, TH, FR, SA or SU.');
        $failure->part = 'WKST';

        return $failure;
    }

    public static function notPositiveInteger(string $part): self
    {
        $failure = new self("The recurrence rule is not valid: {$part} is not a positive integer.");
        $failure->part = $part;

        return $failure;
    }

    public static function outOfRange(string $part, int $low, int $high): self
    {
        $failure = new self("The recurrence rule is not valid: {$part} takes integers from {$low} to {$high}.");
        $failure->part = $part;
        $failure->low = $low;
        $failure->high = $high;

        return $failure;
    }

    public static function outOfRangeOrZero(string $part, int $low, int $high): self
    {
        $failure = new self("The recurrence rule is not valid: {$part} takes integers from {$low} to {$high}, zero excluded.");
        $failure->part = $part;
        $failure->low = $low;
        $failure->high = $high;

        return $failure;
    }

    public static function countWithUntil(): self
    {
        return new self('The recurrence rule is not valid: COUNT and UNTIL exclude each other.');
    }

    public static function ordinalDayFrequency(): self
    {
        $failure = new self('The recurrence rule is not valid: an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO.');
        $failure->part = 'BYDAY';

        return $failure;
    }

    public static function monthDayWeekly(): self
    {
        $failure = new self('The recurrence rule is not valid: BYMONTHDAY does not go with FREQ=WEEKLY.');
        $failure->part = 'BYMONTHDAY';

        return $failure;
    }

    public static function yearDayFrequency(): self
    {
        $failure = new self('The recurrence rule is not valid: BYYEARDAY does not go with FREQ=DAILY, WEEKLY or MONTHLY.');
        $failure->part = 'BYYEARDAY';

        return $failure;
    }

    public static function weekNoNotYearly(): self
    {
        $failure = new self('The recurrence rule is not valid: BYWEEKNO needs FREQ=YEARLY.');
        $failure->part = 'BYWEEKNO';

        return $failure;
    }

    public static function bySetPosAlone(): self
    {
        $failure = new self('The recurrence rule is not valid: BYSETPOS needs another BYxxx rule part.');
        $failure->part = 'BYSETPOS';

        return $failure;
    }

    public static function notNameValue(int $position): self
    {
        $failure = new self("The recurrence rule is not valid: rule part {$position} is not NAME=VALUE.");
        $failure->position = $position;

        return $failure;
    }

    public static function repeatedPart(string $part): self
    {
        $failure = new self("The recurrence rule is not valid: {$part} appears more than once.");
        $failure->part = $part;

        return $failure;
    }

    public static function unknownPart(string $part): self
    {
        $failure = new self('The recurrence rule is not valid: a rule part is not one of RFC 5545.');
        $failure->part = $part;

        return $failure;
    }

    public static function notIntegerList(string $part): self
    {
        $failure = new self("The recurrence rule is not valid: {$part} is not a list of integers.");
        $failure->part = $part;

        return $failure;
    }

    public static function untilNotMoment(InvalidValueException $previous): self
    {
        $failure = new self('The recurrence rule is not valid: UNTIL is neither DATE nor DATE-TIME text.', $previous);
        $failure->part = 'UNTIL';

        return $failure;
    }

    public static function ordinalOutOfRange(): self
    {
        $failure = new self('The recurrence rule is not valid: a BYDAY ordinal runs from -53 to 53.');
        $failure->part = 'BYDAY';

        return $failure;
    }

    public static function notWeekdayNum(): self
    {
        $failure = new self('The recurrence rule is not valid: a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU.');
        $failure->part = 'BYDAY';

        return $failure;
    }
}
