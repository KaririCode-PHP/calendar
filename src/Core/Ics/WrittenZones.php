<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Core\Recurrence\Civil;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: WrittenZones ───────────────────────────────────────────────
// The time zones of a calendar, each under a TZID of its own.
// ─────────────────────────────────────────────────────────────────────

/**
 * The zones with rules that the events of a calendar use, and the years in
 * which they use them. A TZID can name one zone in a stream. When two zones
 * have the same id, as the "Customized Time Zone" of two files, the first
 * keeps it and the next one gets " (2)", so no event moves to another time.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $zones = WrittenZones::of($calendar);
 *     $zones->name($event->start->zone); // 'Customized Time Zone (2)'
 *
 * References: ADR-005; RFC 5545 §3.6.5, §3.8.3.1.
 *
 * @internal
 */
final readonly class WrittenZones
{
    /** Every year that a zone knows. */
    private const int EVERY_YEAR = 9999;

    /**
     * @param array<string, list<array{string, TimeZone, int, int}>> $zones by id: the TZID, the zone, and its first and last year
     */
    private function __construct(private array $zones) {}

    public static function of(Calendar $calendar): self
    {
        $zones = [];

        foreach ($calendar->events as $event) {
            foreach (self::uses($event) as [$zone, $year]) {
                $same = $zones[$zone->id] ?? [];
                $index = self::index($same, $zone);
                [$name, $known, $first, $last] = $same[$index] ?? [$zone->id, $zone, $year, $year];
                $same[$index] = [$name, $known, min($first, $year), max($last, $year)];
                $zones[$zone->id] = array_values($same);
            }
        }

        return new self(self::named($zones));
    }

    /** The TZID of a zone that the calendar uses. */
    public function name(TimeZone $zone): string
    {
        $same = $this->zones[$zone->id] ?? [];

        return $same[self::index($same, $zone)][0] ?? $zone->id;
    }

    /**
     * The TZID, the zone, and the first and the last year of each, in the
     * order in which the events name them.
     *
     * @return list<array{string, TimeZone, int, int}>
     */
    public function all(): array
    {
        return array_merge(...array_values($this->zones));
    }

    /**
     * Each zone with rules of an event, with a year in which it is used.
     *
     * @return list<array{TimeZone, int}>
     */
    private static function uses(Event $event): array
    {
        $moments = array_filter([$event->start, $event->end, $event->recurrenceId, ...$event->additions, ...$event->exclusions]);
        $uses = array_map(static fn(Moment $moment): array => [$moment->zone, Civil::date($moment->day())[0]], array_values($moments));

        if ($event->rule !== null) {
            $uses[] = [$event->start->zone, self::lastYear($event, $event->rule->until)];
        }

        return array_values(array_filter($uses, static fn(array $use): bool => $use[0]->hasRules()));
    }

    /**
     * The last year of a rule. One without UNTIL can go on for ever, or for
     * any time with COUNT. PHP reads an IANA zone from its own database, so
     * only a zone that a stream defines needs every year that it knows.
     */
    private static function lastYear(Event $event, ?Moment $until): int
    {
        return match (true) {
            $until !== null => Civil::date($until->day())[0],
            $event->start->zone->isDefined() => self::EVERY_YEAR,
            default => Civil::date($event->start->day())[0],
        };
    }

    /**
     * Where the zone stands among those of its id; one after the last when it is not there.
     *
     * @param list<array{string, TimeZone, int, int}> $same
     */
    private static function index(array $same, TimeZone $zone): int
    {
        foreach ($same as $index => [, $known]) {
            if ($known === $zone || $known->equals($zone)) {
                return $index;
            }
        }

        return count($same);
    }

    /**
     * Gives every zone after the first of an id a name that no other has.
     *
     * @param array<string, list<array{string, TimeZone, int, int}>> $zones
     *
     * @return array<string, list<array{string, TimeZone, int, int}>>
     */
    private static function named(array $zones): array
    {
        [$named, $taken] = [[], $zones];

        foreach ($zones as $id => $same) {
            $number = 2;

            foreach ($same as $index => [$name, $zone, $first, $last]) {
                while ($index > 0 && isset($taken[$name = $id . ' (' . $number . ')'])) {
                    ++$number;
                }

                $taken[$name] = $same;
                $named[$id][] = [$name, $zone, $first, $last];
            }
        }

        return $named;
    }
}
