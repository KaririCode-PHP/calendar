<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Exception\InvalidValueException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Values ─────────────────────────────────────────────────────
// The value types of RFC 5545 §3.3 the reader needs.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads property values: TEXT with its escapes, INTEGER, UTC-OFFSET,
 * DURATION, and DATE or DATE-TIME with the zone its TZID names, alone or
 * as a list. A VALUE parameter must agree with the text; without it the
 * text decides, as many writers leave VALUE=DATE out. A time without TZID
 * or Z is floating. A value that does not parse is refused with the
 * property it came from.
 *
 * Preconditions: $zones holds every TZID the stream defines or names.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $start = (new Values($zones))->moment($vevent->required('DTSTART'));
 *
 * References: ADR-003; RFC 5545 §3.3.
 *
 * @internal
 */
final readonly class Values
{
    public function __construct(private Zones $zones) {}

    /** TEXT (RFC 5545 §3.3.11): \n is a new line, \\, \; and \, the characters themselves. */
    public static function text(ContentLine $line): string
    {
        return preg_replace_callback('/\\\\(.?)/s', static fn(array $match): string => match ($match[1]) {
            'n', 'N' => "\n",
            default => $match[1],
        }, $line->value) ?? $line->value;
    }

    public static function integer(ContentLine $line): int
    {
        if (preg_match('/\A[+-]?\d{1,10}\z/', $line->value) !== 1) {
            throw StreamRejectedException::invalidValue($line->name, 'an integer was expected');
        }

        return (int) $line->value;
    }

    /** UTC-OFFSET (RFC 5545 §3.3.14): ±HHMM or ±HHMMSS, in seconds. */
    public static function offset(ContentLine $line): int
    {
        if (preg_match('/\A([+-])([01]\d|2[0-3])([0-5]\d)([0-5]\d)?\z/', $line->value, $parts) !== 1) {
            throw StreamRejectedException::invalidValue($line->name, 'an offset ±HHMM or ±HHMMSS was expected');
        }

        [$hours, $minutes, $seconds] = array_map(intval(...), [$parts[2], $parts[3], $parts[4] ?? '0']);
        $total = $hours * 3600 + $minutes * 60 + $seconds;

        return $parts[1] === '-' ? -$total : $total;
    }

    public static function duration(ContentLine $line): Duration
    {
        try {
            return Duration::parse($line->value);
        } catch (InvalidValueException) {
            throw StreamRejectedException::invalidValue($line->name, 'a non-negative DURATION was expected');
        }
    }

    public function moment(ContentLine $line): Moment
    {
        $moments = $this->moments($line);

        if (count($moments) !== 1) {
            throw StreamRejectedException::invalidValue($line->name, 'one DATE or DATE-TIME was expected');
        }

        return $moments[0];
    }

    /**
     * A list of DATE or DATE-TIME values, as RDATE and EXDATE carry.
     *
     * @return list<Moment>
     */
    public function moments(ContentLine $line): array
    {
        $type = strtoupper($line->parameter('VALUE') ?? '');

        if ($type === 'PERIOD') {
            throw StreamRejectedException::unsupported($line->name . ' values of type PERIOD');
        }

        if (!in_array(needle: $type, haystack: ['', 'DATE', 'DATE-TIME'], strict: true)) {
            throw StreamRejectedException::invalidValue($line->name, 'VALUE=' . $type . ' is not DATE or DATE-TIME');
        }

        $tzid = $line->parameter('TZID');
        $zone = $tzid === null ? null : $this->zones->zone($tzid);

        return array_map(static fn(string $text): Moment => self::one(line: $line, text: $text, form: [$type, $zone]), explode(',', $line->value));
    }

    /**
     * @param array{string, ?TimeZone} $form the VALUE parameter, empty when absent, and the zone of TZID
     */
    private static function one(ContentLine $line, string $text, array $form): Moment
    {
        [$type, $zone] = $form;

        try {
            $moment = Moment::parse($text, $zone);
        } catch (InvalidValueException) {
            throw StreamRejectedException::invalidValue($line->name, '"' . $text . '" is not DATE or DATE-TIME text');
        }

        if ($type !== '' && $moment->isDate !== ($type === 'DATE')) {
            throw StreamRejectedException::invalidValue($line->name, 'VALUE=' . $type . ' holds a ' . ($moment->isDate ? 'date' : 'time'));
        }

        return $moment;
    }
}
