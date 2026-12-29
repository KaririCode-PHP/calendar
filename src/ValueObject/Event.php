<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\InvalidEventException;

// ── ValueObject: Event ───────────────────────────────────────────────
// A VEVENT: when it starts, how long it lasts and how it repeats.
// ─────────────────────────────────────────────────────────────────────

/**
 * A meeting, a booking, a class or a bill on a calendar, once or repeated by a
 * rule: the event of RFC 5545 §3.6.1. Its length comes from an end (DTEND), an
 * exact length that every occurrence keeps, or from a duration, nominal
 * in days; with neither, an all-day event lasts one day and a timed one
 * no time. An event with a recurrence id overrides one occurrence of the
 * event with the same UID. The constructor refuses an end before the
 * start, an end that is not of the start's kind (date, floating or
 * zoned), an end with a duration, an addition (RDATE) that is a date
 * when the start is a time or the reverse, and a timed exclusion on an
 * all-day event.
 *
 * Preconditions: a UID of 1 to 1024 characters of UTF-8 text without
 * control characters; a summary, description and location of UTF-8
 * text.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 * use KaririCode\Calendar\ValueObject\TimeZone;
 *
 * $start = Moment::parse('20261221T090000', TimeZone::named('America/Sao_Paulo'));
 * $standup = new Event('standup@example.com', $start, duration: Duration::parse('PT15M'),
 *     summary: 'Stand-up', rule: RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO,WE,FR'));
 *
 * assert($standup->isRecurring() && !$standup->isAllDay() && $standup->isBusy());
 * ```
 *
 * References: ADR-002; RFC 5545 §3.6.1, §3.8.2.2, §3.8.5.
 *
 * @api
 */
final readonly class Event
{
    /**
     * @param list<Moment> $additions RDATE: occurrences beyond the rule
     * @param list<Moment> $exclusions EXDATE: occurrences taken out
     */
    public function __construct(
        public string $uid,
        public Moment $start,
        public ?Moment $end = null,
        public ?Duration $duration = null,
        public string $summary = '',
        public string $description = '',
        public string $location = '',
        public ?EventStatus $status = null,
        public Transparency $transparency = Transparency::Opaque,
        public int $sequence = 0,
        public ?RecurrenceRule $rule = null,
        public array $additions = [],
        public array $exclusions = [],
        public ?Moment $recurrenceId = null,
        public ?DateTimeImmutable $stamp = null,
    ) {
        $this->checkIdentity();
        $this->checkEnd();
        $this->checkSets();
    }

    public function isAllDay(): bool
    {
        return $this->start->isDate;
    }

    public function isRecurring(): bool
    {
        return $this->rule !== null || $this->additions !== [];
    }

    /** True for an event that overrides one occurrence of another (RECURRENCE-ID). */
    public function isOverride(): bool
    {
        return $this->recurrenceId !== null;
    }

    /** True for an event that takes time on a free/busy view: opaque and not cancelled (RFC 5545 §3.8.2.7). */
    public function isBusy(): bool
    {
        return $this->transparency === Transparency::Opaque && $this->status !== EventStatus::Cancelled;
    }

    private function checkIdentity(): void
    {
        if ($this->uid === '' || mb_strlen($this->uid) > 1024 || preg_match('/[\x00-\x1F\x7F]/u', $this->uid) !== 0) {
            throw InvalidEventException::uidNotText();
        }

        foreach ([$this->summary, $this->description, $this->location] as $text) {
            if (!mb_check_encoding($text, 'UTF-8')) {
                throw InvalidEventException::textNotUtf8();
            }
        }

        if ($this->sequence < 0) {
            throw InvalidEventException::negativeSequence();
        }
    }

    private function checkEnd(): void
    {
        if ($this->end !== null && $this->duration !== null) {
            throw InvalidEventException::endAndDuration();
        }

        if ($this->duration !== null && $this->start->isDate && $this->duration->seconds !== 0) {
            throw InvalidEventException::allDayPartOfDay();
        }

        if ($this->end === null) {
            return;
        }

        if (!self::sameKind($this->start, $this->end)) {
            throw InvalidEventException::endOfAnotherKind();
        }

        if (self::position($this->end) < self::position($this->start)) {
            throw InvalidEventException::endBeforeStart();
        }
    }

    private function checkSets(): void
    {
        foreach ($this->additions as $addition) {
            if ($addition->isDate !== $this->start->isDate) {
                throw InvalidEventException::additionOfAnotherKind();
            }
        }

        foreach ($this->exclusions as $exclusion) {
            if ($this->start->isDate && !$exclusion->isDate) {
                throw InvalidEventException::allDayExcludesTimes();
            }
        }
    }

    private static function sameKind(Moment $first, Moment $second): bool
    {
        return self::kind($first) === self::kind($second);
    }

    private static function kind(Moment $moment): string
    {
        return match (true) {
            $moment->isDate => 'date',
            $moment->isFloating() => 'floating time',
            default => 'time with a zone',
        };
    }

    /** Where a value lies: the wall clock for dates and floating times, the instant for times with a zone. */
    private static function position(Moment $moment): int
    {
        return $moment->isFloating() ? $moment->wall : $moment->timestamp();
    }
}
