<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Enum\Frequency;
use KaririCode\Calendar\Enum\Weekday;
use KaririCode\Calendar\Exception\InvalidRuleException;
use KaririCode\Calendar\Exception\InvalidValueException;

// ── ValueObject: RecurrenceRule ──────────────────────────────────────
// An RRULE: how an event repeats, checked against RFC 5545.
// ─────────────────────────────────────────────────────────────────────

/**
 * The RECUR value of RFC 5545 §3.3.10. The constructor refuses what the
 * RFC forbids: COUNT with UNTIL, an ordinal BYDAY outside MONTHLY and
 * YEARLY (or with BYWEEKNO), BYMONTHDAY with WEEKLY, BYYEARDAY with
 * DAILY, WEEKLY or MONTHLY, BYWEEKNO outside YEARLY, BYSETPOS alone, and
 * values out of their ranges. BYSECOND=60, a leap second, is refused as
 * well: the package does not expand leap seconds. parse() reads the text
 * with its parts in any order; format() writes FREQ first.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 *
 * $rule = RecurrenceRule::parse('FREQ=MONTHLY;BYDAY=-1FR;COUNT=6');
 *
 * assert($rule->count === 6 && $rule->byDay[0]->ordinal === -1);
 * assert($rule->format() === 'FREQ=MONTHLY;COUNT=6;BYDAY=-1FR');
 * ```
 *
 * References: ADR-002; RFC 5545 §3.3.10, §3.8.5.3.
 *
 * @api
 */
final readonly class RecurrenceRule
{
    private const int MAX_NUMBER = 2_147_483_647;

    /** The integer lists in the order of checkLists(): their names and ranges; signed lists exclude zero. */
    private const array LISTS = [
        ['BYSECOND', 0, 59, false],
        ['BYMINUTE', 0, 59, false],
        ['BYHOUR', 0, 23, false],
        ['BYMONTHDAY', -31, 31, true],
        ['BYYEARDAY', -366, 366, true],
        ['BYWEEKNO', -53, 53, true],
        ['BYMONTH', 1, 12, false],
        ['BYSETPOS', -366, 366, true],
    ];

    /**
     * @param list<int> $bySecond
     * @param list<int> $byMinute
     * @param list<int> $byHour
     * @param list<WeekdayNum> $byDay
     * @param list<int> $byMonthDay
     * @param list<int> $byYearDay
     * @param list<int> $byWeekNo
     * @param list<int> $byMonth
     * @param list<int> $bySetPos
     */
    public function __construct(
        public Frequency $frequency,
        public int $interval = 1,
        public ?int $count = null,
        public ?Moment $until = null,
        public array $bySecond = [],
        public array $byMinute = [],
        public array $byHour = [],
        public array $byDay = [],
        public array $byMonthDay = [],
        public array $byYearDay = [],
        public array $byWeekNo = [],
        public array $byMonth = [],
        public array $bySetPos = [],
        public Weekday $weekStart = Weekday::Monday,
    ) {
        $this->checkBounds();
        $this->checkLists();
        $this->checkDays();
        $this->checkPeriods();
    }

    /** RECUR text, with or without the "RRULE:" prefix; names and values are read without regard to case. */
    public static function parse(string $text): self
    {
        $parts = self::parts(strtoupper(trim($text)));

        if (!isset($parts['FREQ'])) {
            throw InvalidRuleException::frequencyMissing();
        }

        return new self(
            frequency: Frequency::tryFrom($parts['FREQ']) ?? throw InvalidRuleException::unknownFrequency(),
            interval: isset($parts['INTERVAL']) ? self::number('INTERVAL', $parts['INTERVAL']) : 1,
            count: isset($parts['COUNT']) ? self::number('COUNT', $parts['COUNT']) : null,
            until: isset($parts['UNTIL']) ? self::until($parts['UNTIL']) : null,
            bySecond: self::integers('BYSECOND', $parts),
            byMinute: self::integers('BYMINUTE', $parts),
            byHour: self::integers('BYHOUR', $parts),
            byDay: isset($parts['BYDAY']) ? array_map(WeekdayNum::parse(...), explode(',', $parts['BYDAY'])) : [],
            byMonthDay: self::integers('BYMONTHDAY', $parts),
            byYearDay: self::integers('BYYEARDAY', $parts),
            byWeekNo: self::integers('BYWEEKNO', $parts),
            byMonth: self::integers('BYMONTH', $parts),
            bySetPos: self::integers('BYSETPOS', $parts),
            weekStart: isset($parts['WKST']) ? Weekday::tryFrom($parts['WKST']) ?? throw InvalidRuleException::unknownWeekStart() : Weekday::Monday,
        );
    }

    /**
     * RECUR text with FREQ first, as RFC 5545 asks for compatibility. An
     * UNTIL with a zone is written in UTC; given the zone of DTSTART, a
     * floating UNTIL is read on it and written in UTC as well, the form
     * RFC 5545 requires when DTSTART has a zone. When DTSTART is a date,
     * UNTIL is written as the date it has on its own zone (§3.3.10).
     */
    public function format(?TimeZone $startZone = null, bool $startIsDate = false): string
    {
        $parts = ['FREQ=' . $this->frequency->value];
        $parts[] = $this->count === null ? null : 'COUNT=' . $this->count;
        $parts[] = $this->until === null ? null : 'UNTIL=' . ($startIsDate ? Moment::onDay($this->until->day())->format() : self::untilText($this->until, $startZone));
        $parts[] = $this->interval === 1 ? null : 'INTERVAL=' . $this->interval;
        $parts[] = self::listText('BYSECOND', $this->bySecond);
        $parts[] = self::listText('BYMINUTE', $this->byMinute);
        $parts[] = self::listText('BYHOUR', $this->byHour);
        $parts[] = self::listText('BYDAY', array_map(static fn(WeekdayNum $day): string => $day->format(), $this->byDay));
        $parts[] = self::listText('BYMONTHDAY', $this->byMonthDay);
        $parts[] = self::listText('BYYEARDAY', $this->byYearDay);
        $parts[] = self::listText('BYWEEKNO', $this->byWeekNo);
        $parts[] = self::listText('BYMONTH', $this->byMonth);
        $parts[] = self::listText('BYSETPOS', $this->bySetPos);
        $parts[] = $this->weekStart === Weekday::Monday ? null : 'WKST=' . $this->weekStart->value;

        return implode(';', array_filter($parts, static fn(?string $part): bool => $part !== null));
    }

    private function checkBounds(): void
    {
        if ($this->interval < 1 || $this->interval > self::MAX_NUMBER) {
            throw InvalidRuleException::outOfRange(part: 'INTERVAL', low: 1, high: self::MAX_NUMBER);
        }

        if ($this->count !== null && ($this->count < 1 || $this->count > self::MAX_NUMBER)) {
            throw InvalidRuleException::outOfRange(part: 'COUNT', low: 1, high: self::MAX_NUMBER);
        }

        if ($this->count !== null && $this->until !== null) {
            throw InvalidRuleException::countWithUntil();
        }
    }

    private function checkLists(): void
    {
        $lists = [$this->bySecond, $this->byMinute, $this->byHour, $this->byMonthDay, $this->byYearDay, $this->byWeekNo, $this->byMonth, $this->bySetPos];

        foreach (self::LISTS as $index => $range) {
            foreach ($lists[$index] as $value) {
                self::checkValue($value, $range);
            }
        }
    }

    private function checkDays(): void
    {
        $ordinal = array_filter($this->byDay, self::hasOrdinal(...)) !== [];
        $period = $this->frequency === Frequency::Monthly || ($this->frequency === Frequency::Yearly && $this->byWeekNo === []);

        if ($ordinal && !$period) {
            throw InvalidRuleException::ordinalDayFrequency();
        }
    }

    private function checkPeriods(): void
    {
        $frequency = $this->frequency;

        if ($this->byMonthDay !== [] && $frequency === Frequency::Weekly) {
            throw InvalidRuleException::monthDayWeekly();
        }

        if ($this->byYearDay !== [] && in_array(needle: $frequency, haystack: [Frequency::Daily, Frequency::Weekly, Frequency::Monthly], strict: true)) {
            throw InvalidRuleException::yearDayFrequency();
        }

        if ($this->byWeekNo !== [] && $frequency !== Frequency::Yearly) {
            throw InvalidRuleException::weekNoNotYearly();
        }

        $others = [...$this->bySecond, ...$this->byMinute, ...$this->byHour, ...$this->byDay, ...$this->byMonthDay, ...$this->byYearDay, ...$this->byWeekNo, ...$this->byMonth];

        if ($this->bySetPos !== [] && $others === []) {
            throw InvalidRuleException::bySetPosAlone();
        }
    }

    /**
     * @param array{string, int, int, bool} $range
     */
    private static function checkValue(int $value, array $range): void
    {
        [$name, $low, $high, $signed] = $range;

        if ($value < $low || $value > $high || ($signed && $value === 0)) {
            throw $signed ? InvalidRuleException::outOfRangeOrZero(part: $name, low: $low, high: $high) : InvalidRuleException::outOfRange(part: $name, low: $low, high: $high);
        }
    }

    private static function hasOrdinal(WeekdayNum $day): bool
    {
        return $day->ordinal !== 0;
    }

    /**
     * @return array<string, string>
     */
    private static function parts(string $text): array
    {
        $parts = [];

        foreach (explode(';', str_starts_with($text, 'RRULE:') ? substr($text, 6) : $text) as $index => $part) {
            $pair = explode('=', $part);

            if ($part === '' || count($pair) !== 2 || $pair[1] === '') {
                throw InvalidRuleException::notNameValue($index + 1);
            }

            if (!in_array(needle: $pair[0], haystack: ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', 'BYDAY', ...array_column(self::LISTS, 0)], strict: true)) {
                throw InvalidRuleException::unknownPart($pair[0]);
            }

            if (isset($parts[$pair[0]])) {
                throw InvalidRuleException::repeatedPart($pair[0]);
            }

            $parts[$pair[0]] = $pair[1];
        }

        return $parts;
    }

    /**
     * @param array<string, string> $parts
     *
     * @return list<int>
     */
    private static function integers(string $name, array $parts): array
    {
        if (!isset($parts[$name])) {
            return [];
        }

        return array_map(static function (string $value) use ($name): int {
            if (preg_match('/\A[+-]?\d{1,3}\z/', $value) !== 1) {
                throw InvalidRuleException::notIntegerList($name);
            }

            return (int) $value;
        }, explode(',', $parts[$name]));
    }

    private static function number(string $name, string $value): int
    {
        if (preg_match('/\A\d{1,10}\z/', $value) !== 1) {
            throw InvalidRuleException::notPositiveInteger($name);
        }

        return (int) $value;
    }

    private static function until(string $value): Moment
    {
        try {
            return Moment::parse($value);
        } catch (InvalidValueException $refusal) {
            throw InvalidRuleException::untilNotMoment($refusal);
        }
    }

    private static function untilText(Moment $until, ?TimeZone $startZone): string
    {
        if ($until->isDate || ($until->isFloating() && ($startZone === null || $startZone->isFloating()))) {
            return $until->format();
        }

        return ($until->isFloating() && $startZone !== null ? Moment::local($until->wall, $startZone) : $until)->inUtc()->format();
    }

    /**
     * @param list<int|string> $values
     */
    private static function listText(string $name, array $values): ?string
    {
        return $values === [] ? null : $name . '=' . implode(',', $values);
    }
}
