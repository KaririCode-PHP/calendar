<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Core\Recurrence\Civil;
use KaririCode\Calendar\Core\SystemClock;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;
use Psr\Clock\ClockInterface;

// ── Core: IcsWriter ──────────────────────────────────────────────────
// A Calendar into an iCalendar stream (.ics).
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes one iCalendar object (RFC 5545): VERSION:2.0, the PRODID of the
 * calendar and CALSCALE:GREGORIAN; a VTIMEZONE for each zone with rules
 * the events use, which RFC 5545 requires for every TZID; and the events.
 * Lines end in CRLF and fold at 75 octets. DTSTAMP is the event's stamp,
 * or the time of writing by the clock given (the system's in UTC when
 * none). What the writer emits the reader reads back to an equal
 * calendar.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads the clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Core\Ics\IcsWriter;
 * use KaririCode\Calendar\ValueObject\Calendar;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use Psr\Clock\ClockInterface;
 *
 * $clock = new class implements ClockInterface {
 *     public function now(): DateTimeImmutable
 *     {
 *         return new DateTimeImmutable('2026-12-01T00:00:00Z');
 *     }
 * };
 * $event = new Event('review@example.com', Moment::parse('20261221T130000Z'), summary: 'Review');
 * $ics = new IcsWriter($clock)->write(new Calendar([$event]));
 *
 * assert(str_contains($ics, "DTSTAMP:20261201T000000Z\r\n"));
 * assert(str_contains($ics, "SUMMARY:Review\r\n"));
 * ```
 *
 * References: ADR-003; ADR-005; RFC 5545 §3.1, §3.4, §3.6.
 *
 * @api
 */
final readonly class IcsWriter
{
    public function __construct(private ClockInterface $clock = new SystemClock()) {}

    public function write(Calendar $calendar): string
    {
        $now = $this->clock->now();
        $zones = array_map(static fn(array $use): array => ZoneWriter::lines(zone: $use[0], firstYear: $use[1], lastYear: $use[2]), self::zones($calendar));
        $events = array_map(static fn(Event $event): array => EventWriter::lines($event, $now), $calendar->events);
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:' . Text::escape($calendar->productId),
            'CALSCALE:GREGORIAN',
            ...array_merge(...array_values($zones)),
            ...array_merge(...$events),
            'END:VCALENDAR',
        ];

        return implode('', array_map(static fn(string $line): string => Text::fold($line) . "\r\n", $lines));
    }

    /**
     * Each zone with rules the events name, with the first and the last
     * year it is used in.
     *
     * @return array<string, array{TimeZone, int, int}>
     */
    private static function zones(Calendar $calendar): array
    {
        $zones = [];

        foreach ($calendar->events as $event) {
            foreach (self::moments($event) as $moment) {
                if (!$moment->zone->hasRules()) {
                    continue;
                }

                $year = Civil::date($moment->day())[0];
                $known = $zones[$moment->zone->id] ?? [$moment->zone, $year, $year];
                $zones[$moment->zone->id] = [$known[0], min($known[1], $year), max($known[2], $year)];
            }
        }

        return $zones;
    }

    /**
     * @return array<Moment>
     */
    private static function moments(Event $event): array
    {
        return array_filter([$event->start, $event->end, $event->recurrenceId, ...$event->additions, ...$event->exclusions]);
    }
}
