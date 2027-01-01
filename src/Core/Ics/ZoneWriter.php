<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Core\Recurrence\Civil;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: ZoneWriter ─────────────────────────────────────────────────
// The VTIMEZONE a stream needs for each TZID it names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes a zone in VTIMEZONE (RFC 5545 §3.6.5) by its transitions
 * from the first year the calendar uses it to ten years after the last.
 * Transitions that move the clock forward form a DAYLIGHT observance and
 * the others a STANDARD one; each observance gives its first start in
 * DTSTART and the others in RDATE, as local times on the offset before
 * them. A zone without transitions in those years is one STANDARD
 * observance. A reader that knows the IANA name keeps its own database;
 * one that does not reads the same offsets from this block.
 *
 * Preconditions: a zone with rules (named, fixed or defined).
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $lines = ZoneWriter::lines(TimeZone::named('America/New_York'), 2026, 2027);
 *
 * References: ADR-005; RFC 5545 §3.6.5, §3.8.3.
 *
 * @internal
 */
final readonly class ZoneWriter
{
    private const int YEARS_AFTER = 10;

    /** The dates of one RDATE line: 16 KB, so no reader has to take a zone of thousands in one line. */
    private const int DATES = 1000;

    /**
     * @return list<string>
     */
    public static function lines(string $tzid, TimeZone $zone, int $firstYear, int $lastYear): array
    {
        $from = Civil::days(year: $firstYear, month: 1, day: 1) * Civil::DAY;
        $transitions = $zone->transitions($from, Civil::days(year: min(9999, $lastYear + self::YEARS_AFTER) + 1, month: 1, day: 1) * Civil::DAY);
        $observances = $transitions === [] ? [self::fixed($zone, $from)] : self::observances($transitions);

        return ['BEGIN:VTIMEZONE', 'TZID:' . Text::escape($tzid), ...array_merge(...$observances), 'END:VTIMEZONE'];
    }

    /**
     * @return list<string>
     */
    private static function fixed(TimeZone $zone, int $from): array
    {
        $offset = self::offset($zone->offsetAt($from));

        return ['BEGIN:STANDARD', 'DTSTART:' . self::local($from), 'TZOFFSETFROM:' . $offset, 'TZOFFSETTO:' . $offset, 'END:STANDARD'];
    }

    /**
     * @param list<array{int, int, int}> $transitions
     *
     * @return list<list<string>>
     */
    private static function observances(array $transitions): array
    {
        $groups = [];

        foreach ($transitions as [$instant, $before, $after]) {
            $groups[($after > $before ? 'DAYLIGHT' : 'STANDARD') . ' ' . $before . ' ' . $after][] = self::local($instant + $before);
        }

        $blocks = [];

        foreach ($groups as $key => $starts) {
            [$kind, $before, $after] = explode(' ', $key);
            $blocks[] = [
                'BEGIN:' . $kind,
                'DTSTART:' . $starts[0],
                ...array_map(static fn(array $dates): string => 'RDATE:' . implode(',', $dates), array_chunk(array_slice($starts, 1), self::DATES)),
                'TZOFFSETFROM:' . self::offset((int) $before),
                'TZOFFSETTO:' . self::offset((int) $after),
                'END:' . $kind,
            ];
        }

        return $blocks;
    }

    private static function local(int $wall): string
    {
        return Moment::local($wall, TimeZone::floating())->format();
    }

    /** UTC-OFFSET text (RFC 5545 §3.3.14): ±HHMM, with SS when the seconds are not zero; never -0000. */
    private static function offset(int $seconds): string
    {
        $magnitude = abs($seconds);
        $rest = gmdate('s', $magnitude);

        return ($seconds < 0 ? '-' : '+') . gmdate('Hi', $magnitude) . ($rest === '00' ? '' : $rest);
    }
}
