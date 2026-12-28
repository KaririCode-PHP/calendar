<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Enum\Weekday;
use KaririCode\Calendar\Exception\InvalidRuleException;

// ── ValueObject: WeekdayNum ──────────────────────────────────────────
// One entry of BYDAY: a weekday, every one or the nth of a period.
// ─────────────────────────────────────────────────────────────────────

/**
 * A weekday with an optional ordinal: MO is every Monday, 2TU the second
 * Tuesday and -1FR the last Friday of the month or of the year the rule
 * walks. Zero stands for no ordinal.
 *
 * Preconditions: an ordinal from -53 to 53.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Enum\Weekday;
 * use KaririCode\Calendar\ValueObject\WeekdayNum;
 *
 * $lastFriday = WeekdayNum::parse('-1FR');
 *
 * assert($lastFriday->ordinal === -1 && $lastFriday->weekday === Weekday::Friday);
 * assert(new WeekdayNum(Weekday::Tuesday, 2)->format() === '2TU');
 * ```
 *
 * References: ADR-002; RFC 5545 §3.3.10 (weekdaynum).
 *
 * @api
 */
final readonly class WeekdayNum
{
    public function __construct(
        public Weekday $weekday,
        public int $ordinal = 0,
    ) {
        if (abs($ordinal) > 53) {
            throw InvalidRuleException::ordinalOutOfRange();
        }
    }

    public static function parse(string $text): self
    {
        if (preg_match('/\A([+-]?)(\d{0,2})(MO|TU|WE|TH|FR|SA|SU)\z/', strtoupper($text), $parts) !== 1 || ($parts[1] !== '' && $parts[2] === '') || $parts[2] === '0' || $parts[2] === '00') {
            throw InvalidRuleException::notWeekdayNum();
        }

        $ordinal = (int) $parts[2];

        return new self(weekday: Weekday::from($parts[3]), ordinal: $parts[1] === '-' ? -$ordinal : $ordinal);
    }

    public function format(): string
    {
        return ($this->ordinal === 0 ? '' : $this->ordinal) . $this->weekday->value;
    }
}
