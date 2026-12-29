<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidRequestException;
use KaririCode\Calendar\ValueObject\Conflict;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;

// ── Core: Availability ───────────────────────────────────────────────
// Busy time, free time, open slots and double bookings.
// ─────────────────────────────────────────────────────────────────────

/**
 * Free/busy over occurrences, as VFREEBUSY reckons it (RFC 5545 §3.6.4):
 * an occurrence takes time when its event is opaque and not cancelled
 * (TRANSP, STATUS) and it lasts longer than an instant. busy() merges
 * that time within a window, periods that overlap or touch becoming one;
 * free() is the rest of the window; slots() lists the periods of a given
 * length, on a grid from the window's start, that fit in the free time;
 * conflicts() pairs the busy occurrences that share time. Sorting makes
 * each O(n log n), conflicts() adding one step per pair found. Results
 * are on the clock of the window's start; slots() and conflicts() return
 * at most maxOccurrences items.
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
 * use KaririCode\Calendar\Core\Availability;
 * use KaririCode\Calendar\Core\Expander;
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\Period;
 *
 * $review = new Event('review@example.com', Moment::parse('20261221T100000Z'),
 *     duration: Duration::parse('PT1H'));
 * $morning = new Period(
 *     new DateTimeImmutable('2026-12-21T09:00:00Z'),
 *     new DateTimeImmutable('2026-12-21T12:00:00Z'),
 * );
 * $occurrences = new Expander()->expand($review, $morning);
 * $open = new Availability()->slots($occurrences, $morning, lengthSeconds: 3600);
 *
 * assert(count($open) === 2 && $open[1]->start->format('H:i') === '11:00');
 * ```
 *
 * References: ADR-004; RFC 5545 §3.2.9, §3.6.4, §3.8.2.7.
 *
 * @api
 */
final readonly class Availability
{
    public function __construct(private CalendarLimits $limits = new CalendarLimits()) {}

    /**
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<Period>
     */
    public function busy(iterable $occurrences, Period $window): array
    {
        $zone = $window->start->getTimezone();

        return array_map(static fn(array $span): Period => self::period($span, $zone), self::merged($occurrences, $window));
    }

    /**
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<Period>
     */
    public function free(iterable $occurrences, Period $window): array
    {
        $zone = $window->start->getTimezone();

        return array_map(static fn(array $span): Period => self::period($span, $zone), self::gaps($occurrences, $window));
    }

    /**
     * The periods of $lengthSeconds that start on the grid window start +
     * k × $stepSeconds (the length when 0) and fall in free time.
     *
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<Period>
     */
    public function slots(iterable $occurrences, Period $window, int $lengthSeconds, int $stepSeconds = 0): array
    {
        $step = $stepSeconds === 0 ? $lengthSeconds : $stepSeconds;

        if ($lengthSeconds < 1 || $step < 1) {
            throw InvalidRequestException::slotTooShort();
        }

        $origin = $window->start->getTimestamp();
        $found = [];

        foreach (self::gaps($occurrences, $window) as [$from, $to]) {
            for ($start = $origin + intdiv($from - $origin + $step - 1, $step) * $step; $start + $lengthSeconds <= $to; $start += $step) {
                $found[] = [$start, $start + $lengthSeconds];
                $this->limit(count($found));
            }
        }

        $zone = $window->start->getTimezone();

        return array_map(static fn(array $span): Period => self::period($span, $zone), $found);
    }

    /**
     * Each pair of busy occurrences that share time, by the start of the
     * second and then of the first.
     *
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<Conflict>
     */
    public function conflicts(iterable $occurrences): array
    {
        $busy = self::busyOnly($occurrences);
        usort($busy, static fn(Occurrence $first, Occurrence $second): int => [$first->start, $first->end] <=> [$second->start, $second->end]);
        $open = [];
        $found = [];

        foreach ($busy as $occurrence) {
            $open = array_filter($open, static fn(Occurrence $earlier): bool => $earlier->end > $occurrence->start);

            foreach ($open as $earlier) {
                $found[] = new Conflict(first: $earlier, second: $occurrence, overlap: new Period($occurrence->start, min($earlier->end, $occurrence->end)));
                $this->limit(count($found));
            }

            $open[] = $occurrence;
        }

        return $found;
    }

    private function limit(int $count): void
    {
        if ($count > $this->limits->maxOccurrences) {
            throw ExpansionLimitException::occurrences($this->limits->maxOccurrences);
        }
    }

    /**
     * The busy time within the window, merged, as Unix timestamps.
     *
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<array{int, int}>
     */
    private static function merged(iterable $occurrences, Period $window): array
    {
        [$from, $to] = [$window->start->getTimestamp(), $window->end->getTimestamp()];
        $spans = [];

        foreach (self::busyOnly($occurrences) as $occurrence) {
            $start = max($from, $occurrence->start->getTimestamp());
            $end = min($to, $occurrence->end->getTimestamp());

            if ($start < $end) {
                $spans[] = [$start, $end];
            }
        }

        usort($spans, static fn(array $first, array $second): int => $first[0] <=> $second[0]);
        $merged = [];
        $current = null;

        foreach ($spans as $span) {
            if ($current !== null && $span[0] <= $current[1]) {
                $current = [$current[0], max($current[1], $span[1])];

                continue;
            }

            if ($current !== null) {
                $merged[] = $current;
            }

            $current = $span;
        }

        if ($current !== null) {
            $merged[] = $current;
        }

        return $merged;
    }

    /**
     * The free time within the window, as Unix timestamps.
     *
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<array{int, int}>
     */
    private static function gaps(iterable $occurrences, Period $window): array
    {
        $cursor = $window->start->getTimestamp();
        $gaps = [];

        foreach (self::merged($occurrences, $window) as [$start, $end]) {
            if ($start > $cursor) {
                $gaps[] = [$cursor, $start];
            }

            $cursor = $end;
        }

        $end = $window->end->getTimestamp();

        return $cursor < $end ? [...$gaps, [$cursor, $end]] : $gaps;
    }

    /**
     * @param iterable<Occurrence> $occurrences
     *
     * @return list<Occurrence>
     */
    private static function busyOnly(iterable $occurrences): array
    {
        $busy = [];

        foreach ($occurrences as $occurrence) {
            if ($occurrence->isBusy()) {
                $busy[] = $occurrence;
            }
        }

        return $busy;
    }

    /**
     * @param array{int, int} $span
     */
    private static function period(array $span, DateTimeZone $zone): Period
    {
        return new Period((new DateTimeImmutable('@' . $span[0]))->setTimezone($zone), (new DateTimeImmutable('@' . $span[1]))->setTimezone($zone));
    }
}
