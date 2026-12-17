<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Enum\Frequency;
use KaririCode\Calendar\Enum\Weekday;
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
 *     $rule = RecurrenceRule::parse('FREQ=MONTHLY;BYDAY=-1FR;COUNT=6');
 *     $rule->format(); // FREQ=MONTHLY;COUNT=6;BYDAY=-1FR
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
            throw InvalidValueException::invalidRule('FREQ is required');
        }

        return new self(
            frequency: Frequency::tryFrom($parts['FREQ']) ?? throw InvalidValueException::invalidRule('FREQ=' . $parts['FREQ'] . ' is not a frequency'),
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
            weekStart: isset($parts['WKST']) ? Weekday::tryFrom($parts['WKST']) ?? throw InvalidValueException::invalidRule('WKST=' . $parts['WKST'] . ' is not a weekday') : Weekday::Monday,
        );
    }

    /**
     * RECUR text with FREQ first, as RFC 5545 asks for compatibility. An
     * UNTIL with a zone is written in UTC; given the zone of DTSTART, a
     * floating UNTIL is read on it and written in UTC as well, the form
     * RFC 5545 requires when DTSTART has a zone.
     */
    public function format(?TimeZone $startZone = null): string
    {
        $parts = ['FREQ=' . $this->frequency->value];
        $parts[] = $this->count === null ? null : 'COUNT=' . $this->count;
        $parts[] = $this->until === null ? null : 'UNTIL=' . self::untilText($this->until, $startZone);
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
            throw InvalidValueException::invalidRule('INTERVAL is a positive integer');
        }

        if ($this->count !== null && ($this->count < 1 || $this->count > self::MAX_NUMBER)) {
            throw InvalidValueException::invalidRule('COUNT is a positive integer');
        }

        if ($this->count !== null && $this->until !== null) {
            throw InvalidValueException::invalidRule('COUNT and UNTIL exclude each other');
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
        $ordinal = false;

        foreach ($this->byDay as $day) {
            $ordinal = $ordinal || self::hasOrdinal($day);
        }

        $period = $this->frequency === Frequency::Monthly || ($this->frequency === Frequency::Yearly && $this->byWeekNo === []);

        if ($ordinal && !$period) {
            throw InvalidValueException::invalidRule('an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO');
        }
    }

    private function checkPeriods(): void
    {
        $frequency = $this->frequency;

        if ($this->byMonthDay !== [] && $frequency === Frequency::Weekly) {
            throw InvalidValueException::invalidRule('BYMONTHDAY does not go with FREQ=WEEKLY');
        }

        if ($this->byYearDay !== [] && in_array(needle: $frequency, haystack: [Frequency::Daily, Frequency::Weekly, Frequency::Monthly], strict: true)) {
            throw InvalidValueException::invalidRule('BYYEARDAY does not go with FREQ=' . $frequency->value);
        }

        if ($this->byWeekNo !== [] && $frequency !== Frequency::Yearly) {
            throw InvalidValueException::invalidRule('BYWEEKNO needs FREQ=YEARLY');
        }

        $others = [...$this->bySecond, ...$this->byMinute, ...$this->byHour, ...$this->byDay, ...$this->byMonthDay, ...$this->byYearDay, ...$this->byWeekNo, ...$this->byMonth];

        if ($this->bySetPos !== [] && $others === []) {
            throw InvalidValueException::invalidRule('BYSETPOS needs another BYxxx rule part');
        }
    }

    /**
     * @param array{string, int, int, bool} $range
     */
    private static function checkValue(int $value, array $range): void
    {
        [$name, $low, $high, $signed] = $range;

        if ($value < $low || $value > $high || ($signed && $value === 0)) {
            throw InvalidValueException::invalidRule($name . ' takes integers from ' . $low . ' to ' . $high . ($signed ? ', zero excluded' : ''));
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
            $pair = explode('=', $part, 2);

            if ($part === '' || count($pair) !== 2 || $pair[1] === '') {
                throw InvalidValueException::invalidRule('rule part ' . ($index + 1) . ' is not NAME=VALUE');
            }

            if (isset($parts[$pair[0]]) || !in_array(needle: $pair[0], haystack: ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', 'BYDAY', ...array_column(self::LISTS, 0)], strict: true)) {
                throw InvalidValueException::invalidRule($pair[0] . ' is repeated or is not a rule part of RFC 5545');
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
                throw InvalidValueException::invalidRule($name . '=' . $value . ' is not a list of integers');
            }

            return (int) $value;
        }, explode(',', $parts[$name]));
    }

    private static function number(string $name, string $value): int
    {
        if (preg_match('/\A\d{1,10}\z/', $value) !== 1) {
            throw InvalidValueException::invalidRule($name . '=' . $value . ' is not a positive integer');
        }

        return (int) $value;
    }

    private static function until(string $value): Moment
    {
        try {
            return Moment::parse($value);
        } catch (InvalidValueException) {
            throw InvalidValueException::invalidRule('UNTIL=' . $value . ' is neither DATE nor DATE-TIME text');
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
