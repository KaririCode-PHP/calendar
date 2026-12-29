<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use DateTimeInterface;
use KaririCode\Calendar\Core\Recurrence\Civil;
use KaririCode\Calendar\Exception\InvalidPeriodException;

// ── ValueObject: Moment ──────────────────────────────────────────────
// A DATE or DATE-TIME value of iCalendar, with the zone it is read in.
// ─────────────────────────────────────────────────────────────────────

/**
 * Says when an event starts or ends, as people write it, in one of the three
 * forms of an iCalendar time or as a date: a wall-clock time in
 * a zone (UTC or a TZID), a floating wall-clock time, and a date without
 * time. The value keeps the wall clock, so a recurrence advances by the
 * clock people read and not by elapsed seconds; timestamp() and
 * dateTime() place it on the time line, a floating value or a date on the
 * zone the caller names (UTC when none).
 *
 * Preconditions: years from 1 to 9999.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\ValueObject\Moment;
 *
 * $nine = new DateTimeImmutable('2026-12-21 09:00', new DateTimeZone('America/Sao_Paulo'));
 * $start = Moment::of($nine);
 *
 * assert($start->format() === '20261221T090000' && $start->zone->id === 'America/Sao_Paulo');
 * assert($start->inUtc()->format() === '20261221T120000Z');
 * ```
 *
 * References: ADR-005; RFC 5545 §3.3.4, §3.3.5.
 *
 * @api
 */
final readonly class Moment
{
    private const int FIRST = -62135596800;

    private const int LAST = 253402300799;

    private function __construct(
        public int $wall,
        public TimeZone $zone,
        public bool $isDate,
    ) {}

    /** A wall-clock time, in seconds since 1970-01-01T00:00:00 read as if it were UTC, on a zone. */
    public static function local(int $wall, TimeZone $zone): self
    {
        return new self(wall: self::inRange($wall), zone: $zone, isDate: false);
    }

    /** The point on the time line a DateTimeInterface names, on its zone: UTC, an IANA zone or a fixed offset. */
    public static function of(DateTimeInterface $dateTime): self
    {
        return self::local($dateTime->getTimestamp() + $dateTime->getOffset(), TimeZone::of($dateTime->getTimezone()));
    }

    /** The wall clock of a DateTimeInterface with its zone dropped: a floating time. */
    public static function floating(DateTimeInterface $wallClock): self
    {
        return self::local($wallClock->getTimestamp() + $wallClock->getOffset(), TimeZone::floating());
    }

    /** A date without a time: an all-day value. */
    public static function date(int $year, int $month, int $day): self
    {
        if ($month < 1 || $month > 12 || $day < 1 || $day > Civil::monthLength($year, $month)) {
            throw InvalidPeriodException::notADate();
        }

        return self::onDay(Civil::days(year: $year, month: $month, day: $day));
    }

    /** The date a day count names: days since 1970-01-01. */
    public static function onDay(int $days): self
    {
        return new self(wall: self::inRange($days * Civil::DAY), zone: TimeZone::floating(), isDate: true);
    }

    /**
     * DATE text (YYYYMMDD) or DATE-TIME text (YYYYMMDDTHHMMSS, with Z for
     * UTC); a time without Z is read on $zone, floating when none is given.
     */
    public static function parse(string $text, ?TimeZone $zone = null): self
    {
        if (preg_match('/\A(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})(Z?))?\z/', $text, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw InvalidPeriodException::notMomentText();
        }

        [, $year, $month, $day, $hour, $minute, $second] = array_map(intval(...), $parts);
        $date = self::date(year: $year, month: $month, day: $day);

        if (strlen($text) === 8) {
            return $date;
        }


        if ($hour > 23 || $minute > 59 || $second > 59) {
            throw InvalidPeriodException::notTimeOfDay();
        }

        $clock = $parts[7] === 'Z' ? TimeZone::utc() : $zone ?? TimeZone::floating();

        return self::local($date->wall + $hour * 3600 + $minute * 60 + $second, $clock);
    }

    /** The value as iCalendar text: YYYYMMDD for a date, YYYYMMDDTHHMMSS with Z on UTC. */
    public function format(): string
    {
        [$year, $month, $day, $hour, $minute, $second] = Civil::parts($this->wall);
        $date = sprintf('%04d%02d%02d', $year, $month, $day);

        if ($this->isDate) {
            return $date;
        }

        return sprintf('%sT%02d%02d%02d%s', $date, $hour, $minute, $second, $this->zone->isUtc() ? 'Z' : '');
    }

    /** The same instant on UTC; a floating time or a date read as UTC. */
    public function inUtc(): self
    {
        return self::local($this->timestamp(), TimeZone::utc());
    }

    /** The day of the wall clock, as days since 1970-01-01. */
    public function day(): int
    {
        return Civil::dayOf($this->wall);
    }

    /** True for a time without zone: floating, or a date. */
    public function isFloating(): bool
    {
        return $this->zone->isFloating();
    }

    /** Seconds since the Unix epoch; a floating time or a date read on $floatingIn, or UTC. */
    public function timestamp(?TimeZone $floatingIn = null): int
    {
        return $this->clock($floatingIn)->lenientInstant($this->wall);
    }

    /** The point on the time line on the value's zone; a floating time or a date on $floatingIn, or UTC. */
    public function dateTime(?TimeZone $floatingIn = null): DateTimeImmutable
    {
        $clock = $this->clock($floatingIn);

        return $clock->dateTime($clock->lenientInstant($this->wall));
    }

    public function equals(self $other): bool
    {
        return $this->wall === $other->wall && $this->isDate === $other->isDate && $this->zone->equals($other->zone);
    }

    private function clock(?TimeZone $floatingIn): TimeZone
    {
        return $this->zone->isFloating() ? $floatingIn ?? TimeZone::utc() : $this->zone;
    }

    private static function inRange(int $wall): int
    {
        if ($wall < self::FIRST || $wall > self::LAST) {
            throw InvalidPeriodException::yearOutOfRange();
        }

        return $wall;
    }
}
