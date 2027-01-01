<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Exception\NotACalendarException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\Exception\UnsupportedFeatureException;
use KaririCode\Calendar\Exception\UnsupportedVersionException;
use KaririCode\Calendar\ValueObject\Calendar;

// ── Core: IcsReader ──────────────────────────────────────────────────
// An iCalendar stream (.ics) into a Calendar.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads one iCalendar object (RFC 5545): a VCALENDAR with VERSION:2.0 on
 * the Gregorian calendar, its time zones and its events. Other
 * components (VTODO, VJOURNAL, VFREEBUSY, VALARM and extensions) are
 * parsed for structure and left aside. The reader rejects rather than
 * guesses: a stream out of the grammar, over the limits or with a value
 * that does not parse ends in a StreamRejectedException, and an event or
 * a rule that breaks the rules of RFC 5545 in an InvalidValueException.
 * Nothing of a rejected stream is returned.
 *
 * Preconditions: none; the stream is untrusted input.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'BEGIN:VEVENT',
 *     'UID:review@example.com',
 *     'DTSTAMP:20261201T000000Z',
 *     'DTSTART:20261221T130000Z',
 *     'SUMMARY:Sprint review',
 *     'END:VEVENT',
 *     'END:VCALENDAR',
 * ]);
 * $calendar = new IcsReader()->read($ics);
 *
 * assert($calendar->events[0]->summary === 'Sprint review');
 * assert($calendar->events[0]->start->format() === '20261221T130000Z');
 * ```
 *
 * References: ADR-003; ADR-005; RFC 5545 §3.4, §3.6, §3.7; ASVS 5.0
 * V2.2.1, V15.2.2.
 *
 * @api
 */
final readonly class IcsReader
{
    public function __construct(private CalendarLimits $limits = new CalendarLimits()) {}

    public function read(string $stream): Calendar
    {
        $root = (new ComponentParser($this->limits))->parse((new LineReader($this->limits))->lines($stream));
        $this->check($root);
        $budget = new Budget(steps: $this->limits->maxSteps, occurrences: $this->limits->maxOccurrences);
        $reader = new EventReader(new Values(Zones::read($root->children('VTIMEZONE'), $budget)));
        $productId = $root->one('PRODID');
        $components = $root->children('VEVENT');
        unset($root);
        $events = [];

        foreach (array_keys($components) as $index) {
            $events[] = $reader->read($components[$index]);
            unset($components[$index]); // its lines are not needed beside its event
        }

        return new Calendar(events: $events, productId: $productId === null ? Calendar::PRODUCT_ID : Values::text($productId));
    }

    private function check(Component $root): void
    {
        if ($root->name !== 'VCALENDAR') {
            throw NotACalendarException::otherRoot();
        }

        $version = $root->required('VERSION')->value;

        if ($version !== '2.0') {
            throw UnsupportedVersionException::notRfc5545($version);
        }

        $scale = $root->one('CALSCALE');

        if ($scale !== null && strtoupper($scale->value) !== 'GREGORIAN') {
            throw UnsupportedFeatureException::calendarScale($scale->value);
        }
    }
}
