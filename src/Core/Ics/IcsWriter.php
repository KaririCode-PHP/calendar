<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use Generator;
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\SystemClock;
use KaririCode\Calendar\Exception\LineTooLongException;
use KaririCode\Calendar\Exception\StreamTooLargeException;
use KaririCode\Calendar\ValueObject\Calendar;
use Psr\Clock\ClockInterface;

// ── Core: IcsWriter ──────────────────────────────────────────────────
// A Calendar into an iCalendar stream (.ics).
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes one iCalendar object (RFC 5545): VERSION:2.0, the PRODID of the
 * calendar and CALSCALE:GREGORIAN; a VTIMEZONE for each zone with rules
 * the events use, which RFC 5545 requires for every TZID, each with a TZID
 * of its own when two have the same id; and the events.
 * Lines end in CRLF and fold at 75 octets. DTSTAMP is the event's stamp,
 * or the time of writing by the clock given (the system's in UTC when
 * none). What the writer emits the reader reads back to an equal
 * calendar. With limits it stops at maxBytes and maxLineBytes, as a reader
 * with the same limits would refuse the text.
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
    /** @param CalendarLimits|null $limits stops the text at maxBytes and maxLineBytes; null for no limit */
    public function __construct(
        private ClockInterface $clock = new SystemClock(),
        private ?CalendarLimits $limits = null,
    ) {}

    public function write(Calendar $calendar): string
    {
        $text = '';
        $number = 1; // of the physical line, as the reader counts

        foreach ($this->lines($calendar) as $line) {
            $folded = Text::fold($line) . "\r\n";
            $text .= $folded;
            $this->check(line: $line, number: $number, bytes: strlen($text));
            $number += substr_count($folded, "\n");
        }

        return $text;
    }

    /**
     * The content lines, before they are folded.
     *
     * @return Generator<int, string, mixed, void>
     */
    private function lines(Calendar $calendar): Generator
    {
        $now = $this->clock->now();
        $zones = WrittenZones::of($calendar);
        yield from ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:' . Text::escape($calendar->productId), 'CALSCALE:GREGORIAN'];

        foreach ($zones->all() as [$tzid, $zone, $first, $last]) {
            yield from ZoneWriter::lines(tzid: $tzid, zone: $zone, firstYear: $first, lastYear: $last);
        }

        foreach ($calendar->events as $event) {
            yield from (new EventWriter($zones))->lines($event, $now);
        }

        yield 'END:VCALENDAR';
    }

    private function check(string $line, int $number, int $bytes): void
    {
        if ($this->limits === null) {
            return;
        }

        if (strlen($line) > $this->limits->maxLineBytes) {
            throw LineTooLongException::beyond($number, $this->limits->maxLineBytes);
        }

        if ($bytes > $this->limits->maxBytes) {
            throw StreamTooLargeException::beyond($this->limits->maxBytes);
        }
    }
}
