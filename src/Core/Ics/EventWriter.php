<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use DateTimeImmutable;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;

// ── Core: EventWriter ────────────────────────────────────────────────
// An Event into the content lines of a VEVENT.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes an event as RFC 5545 §3.6.1 lays it out: UID and DTSTAMP, the
 * times with VALUE=DATE for dates, TZID for zones with rules and Z for
 * UTC, the rule with UNTIL in UTC when DTSTART has a zone and as a date
 * when it is one, RDATE and
 * EXDATE grouped by form and zone, and the text properties escaped.
 * Properties at their default (STATUS absent, TRANSP OPAQUE, SEQUENCE 0,
 * empty text) are left out.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $lines = (new EventWriter(WrittenZones::of($calendar)))->lines($event, $now);
 *
 * References: ADR-003; RFC 5545 §3.6.1, §3.8.
 *
 * @internal
 */
final readonly class EventWriter
{
    public function __construct(private WrittenZones $zones) {}

    /**
     * @return list<string>
     */
    public function lines(Event $event, DateTimeImmutable $now): array
    {
        return [
            'BEGIN:VEVENT',
            'UID:' . Text::escape($event->uid),
            'DTSTAMP:' . Moment::of($event->stamp ?? $now)->inUtc()->format(),
            $this->time('DTSTART', [$event->start]),
            ...$this->length($event),
            ...($event->rule === null ? [] : ['RRULE:' . $event->rule->format($event->start->zone, $event->start->isDate)]),
            ...$this->times('RDATE', $event->additions),
            ...$this->times('EXDATE', $event->exclusions),
            ...($event->recurrenceId === null ? [] : [$this->time('RECURRENCE-ID', [$event->recurrenceId])]),
            ...self::text('SUMMARY', $event->summary),
            ...self::text('DESCRIPTION', $event->description),
            ...self::text('LOCATION', $event->location),
            ...($event->status === null ? [] : ['STATUS:' . $event->status->value]),
            ...($event->transparency === Transparency::Opaque ? [] : ['TRANSP:' . $event->transparency->value]),
            ...($event->sequence === 0 ? [] : ['SEQUENCE:' . $event->sequence]),
            'END:VEVENT',
        ];
    }

    /**
     * @return list<string>
     */
    private function length(Event $event): array
    {
        if ($event->end !== null) {
            return [$this->time('DTEND', [$event->end])];
        }

        return $event->duration === null ? [] : ['DURATION:' . $event->duration->format()];
    }

    /**
     * One line per form and zone, each with its values separated by commas.
     *
     * @param list<Moment> $moments
     *
     * @return list<string>
     */
    private function times(string $name, array $moments): array
    {
        $groups = [];

        foreach ($moments as $moment) {
            $groups[$this->form($moment)][] = $moment;
        }

        return array_values(array_map(fn(array $group): string => $this->time($name, $group), $groups));
    }

    /**
     * @param non-empty-list<Moment> $moments of one form and zone
     */
    private function time(string $name, array $moments): string
    {
        $values = implode(',', array_map(static fn(Moment $moment): string => $moment->format(), $moments));

        return $name . $this->form($moments[0]) . ':' . $values;
    }

    /** The parameters of a time: VALUE=DATE, TZID, or none for floating and UTC. */
    private function form(Moment $moment): string
    {
        return match (true) {
            $moment->isDate => ';VALUE=DATE',
            $moment->zone->hasRules() => ';TZID=' . Text::parameter($this->zones->name($moment->zone)),
            default => '',
        };
    }

    /**
     * @return list<string>
     */
    private static function text(string $name, string $value): array
    {
        return $value === '' ? [] : [$name . ':' . Text::escape($value)];
    }
}
