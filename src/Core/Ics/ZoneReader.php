<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Core\Recurrence\Bound;
use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Core\Recurrence\Plan;
use KaririCode\Calendar\Core\Recurrence\Walker;
use KaririCode\Calendar\Exception\MissingPropertyException;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: ZoneReader ─────────────────────────────────────────────────
// A VTIMEZONE into the transitions of the zone it defines.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns the STANDARD and DAYLIGHT observances of a VTIMEZONE into a list
 * of transitions (RFC 5545 §3.6.5). Each observance starts at DTSTART, a
 * local time on the offset TZOFFSETFROM, and starts again at each instance
 * of its RRULE and at each RDATE; from each start on, TZOFFSETTO is in
 * force. A rule without COUNT is followed from 1900 (or its DTSTART, if
 * later) to the end of the year 2199, and the last offset holds after
 * it; Outlook starts its rules in 1601. Before the first start, the
 * TZOFFSETFROM of that start is in force.
 *
 * Preconditions: a VTIMEZONE whose TZID is not an IANA name.
 *
 * Thread-safety: immutable; reading spends the budget.
 *
 * Side effects: spends the budget.
 *
 * Example:
 *
 *     $zone = ZoneReader::read('Eastern Standard Time', $vtimezone, $budget);
 *
 * References: ADR-005; RFC 5545 §3.6.5, §3.8.3.
 *
 * @internal
 */
final readonly class ZoneReader
{
    /** 1900-01-01T00:00:00 as a wall time: where the walk of an observance without COUNT may begin. */
    private const int DAWN = -2208988800;

    /** 2199-12-31T23:59:59 as a wall time: how far an endless observance is followed. */
    private const int HORIZON = 7258118399;

    /** The steps a transition costs besides its walk, because the zone keeps every one of them in memory. */
    private const int TRANSITION = 20;

    public static function read(string $tzid, Component $timezone, Budget $budget): TimeZone
    {
        $observances = array_map(
            static fn(Component $observance): array => self::observance($observance, $budget),
            [...$timezone->children('STANDARD'), ...$timezone->children('DAYLIGHT')],
        );
        $starts = array_merge(...$observances);

        if ($starts === []) {
            throw MissingPropertyException::noObservance();
        }

        usort($starts, static fn(array $first, array $second): int => $first[0] <=> $second[0]);

        return TimeZone::defined(id: $tzid, initialOffset: $starts[0][1], transitions: array_map(static fn(array $start): array => [$start[0], $start[2]], $starts));
    }

    /**
     * Each start of one observance: the instant, the offset before and
     * the offset after.
     *
     * @return list<array{int, int, int}>
     */
    private static function observance(Component $observance, Budget $budget): array
    {
        $values = new Values(Zones::read([], $budget));
        $start = $values->moment($observance->required('DTSTART'));
        $from = Values::offset($observance->required('TZOFFSETFROM'));
        $to = Values::offset($observance->required('TZOFFSETTO'));
        $dates = array_merge(...array_map($values->moments(...), $observance->all('RDATE')));
        $walls = [
            $start->wall,
            ...self::rule(observance: $observance, start: $start, from: $from, budget: $budget),
            ...array_map(static fn(Moment $date): int => $date->isFloating() ? $date->wall : $date->timestamp() + $from, $dates),
        ];

        return array_map(static fn(int $wall): array => [$wall - $from, $from, $to], $walls);
    }

    /**
     * The walls of the observance's RRULE after DTSTART.
     *
     * @return list<int>
     */
    private static function rule(Component $observance, Moment $start, int $from, Budget $budget): array
    {
        $line = $observance->one('RRULE');

        if ($line === null) {
            return [];
        }

        $rule = RecurrenceRule::parse($line->value);
        $bound = Bound::of(until: $rule->until, start: $start, clock: TimeZone::utc());
        $walker = new Walker(Plan::compile($rule, $start->wall));
        $walls = [];

        $target = $rule->count === null ? max($start->wall, self::DAWN) : $start->wall;

        foreach ($walker->walls(cursor: $walker->near($start->wall, $target), startWall: $start->wall + 1, endWall: min(self::HORIZON, $bound->lastWall), budget: $budget) as $wall) {
            if (!$bound->admits($wall, $wall - $from) || ($rule->count !== null && count($walls) + 1 >= $rule->count)) {
                break;
            }

            $budget->spend(self::TRANSITION);
            $walls[] = $wall;
        }

        return $walls;
    }
}
