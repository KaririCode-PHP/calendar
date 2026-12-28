<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Enum;

// ── Enum: Frequency ──────────────────────────────────────────────────
// The FREQ of a recurrence rule.
// ─────────────────────────────────────────────────────────────────────

/**
 * How often a recurrence rule repeats, from the year down to the second
 * (RFC 5545 §3.3.10). The rank orders them: a rule part "expands" at
 * coarser frequencies and "limits" at finer ones.
 *
 * Backed (ARFA 1.3 E-003): the value is the token that names the frequency
 * in iCalendar text, read and written as it is.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Enum\Frequency;
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 *
 * $rule = RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO');
 *
 * assert($rule->frequency === Frequency::Weekly);
 * assert(Frequency::Weekly->rank() < Frequency::Daily->rank());
 * ```
 *
 * References: ADR-002; RFC 5545 §3.3.10.
 *
 * @api
 */
enum Frequency: string
{
    case Yearly = 'YEARLY';
    case Monthly = 'MONTHLY';
    case Weekly = 'WEEKLY';
    case Daily = 'DAILY';
    case Hourly = 'HOURLY';
    case Minutely = 'MINUTELY';
    case Secondly = 'SECONDLY';

    /** 0 for YEARLY up to 6 for SECONDLY. */
    public function rank(): int
    {
        return match ($this) {
            self::Yearly => 0,
            self::Monthly => 1,
            self::Weekly => 2,
            self::Daily => 3,
            self::Hourly => 4,
            self::Minutely => 5,
            self::Secondly => 6,
        };
    }
}
