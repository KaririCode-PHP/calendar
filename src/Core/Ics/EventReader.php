<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

// ── Core: EventReader ────────────────────────────────────────────────
// A VEVENT into an Event.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the properties of a VEVENT the package models (RFC 5545 §3.6.1):
 * UID and DTSTART, which are required, DTEND or DURATION, SUMMARY,
 * DESCRIPTION, LOCATION, STATUS, TRANSP, SEQUENCE, DTSTAMP, RRULE, RDATE,
 * EXDATE and RECURRENCE-ID; other properties are left aside. A property
 * that may appear once and appears twice is refused, and so are EXRULE,
 * which RFC 5545 deprecates, and RECURRENCE-ID with RANGE, which the
 * package does not expand.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $event = (new EventReader($values))->read($vevent);
 *
 * References: ADR-003; RFC 5545 §3.6.1, §3.8.
 *
 * @internal
 */
final readonly class EventReader
{
    public function __construct(private Values $values) {}

    public function read(Component $event): Event
    {
        $this->refuse($event);
        $end = $event->one('DTEND');
        $duration = $event->one('DURATION');
        $rule = $event->one('RRULE');
        $recurrenceId = $event->one('RECURRENCE-ID');
        $stamp = $event->one('DTSTAMP');

        return new Event(
            uid: Values::text($event->required('UID')),
            start: $this->values->moment($event->required('DTSTART')),
            end: $end === null ? null : $this->values->moment($end),
            duration: $duration === null ? null : Values::duration($duration),
            summary: self::text($event, 'SUMMARY'),
            description: self::text($event, 'DESCRIPTION'),
            location: self::text($event, 'LOCATION'),
            status: self::status($event),
            transparency: self::transparency($event),
            sequence: self::sequence($event),
            rule: $rule === null ? null : RecurrenceRule::parse($rule->value),
            additions: $this->list($event, 'RDATE'),
            exclusions: $this->list($event, 'EXDATE'),
            recurrenceId: $recurrenceId === null ? null : $this->values->moment($recurrenceId),
            stamp: $stamp === null ? null : $this->values->moment($stamp)->dateTime(),
        );
    }

    private function refuse(Component $event): void
    {
        if ($event->all('EXRULE') !== []) {
            throw StreamRejectedException::unsupported('EXRULE, which RFC 5545 deprecates');
        }

        if ($event->one('RECURRENCE-ID')?->parameter('RANGE') !== null) {
            throw StreamRejectedException::unsupported('RECURRENCE-ID with RANGE');
        }
    }

    /**
     * @return list<Moment>
     */
    private function list(Component $event, string $name): array
    {
        return array_merge(...array_map($this->values->moments(...), $event->all($name)));
    }

    private static function text(Component $event, string $name): string
    {
        $line = $event->one($name);

        return $line === null ? '' : Values::text($line);
    }

    private static function status(Component $event): ?EventStatus
    {
        $line = $event->one('STATUS');

        return $line === null ? null : EventStatus::tryFrom(strtoupper($line->value)) ?? throw StreamRejectedException::invalidValue('STATUS', 'a VEVENT is TENTATIVE, CONFIRMED or CANCELLED');
    }

    private static function transparency(Component $event): Transparency
    {
        $line = $event->one('TRANSP');

        return $line === null ? Transparency::Opaque : Transparency::tryFrom(strtoupper($line->value)) ?? throw StreamRejectedException::invalidValue('TRANSP', 'OPAQUE or TRANSPARENT was expected');
    }

    private static function sequence(Component $event): int
    {
        $line = $event->one('SEQUENCE');

        return $line === null ? 0 : Values::integer($line);
    }
}
