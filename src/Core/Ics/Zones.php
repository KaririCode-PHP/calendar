<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Exception\InvalidPropertyValueException;
use KaririCode\Calendar\Exception\InvalidValueException;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Zones ──────────────────────────────────────────────────────
// The zone each TZID of a stream names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Resolves the TZID parameters of one stream. A TZID that names a zone of
 * the IANA database is read on that database, which keeps the full
 * history of the zone, even when the stream defines it in VTIMEZONE; any
 * other TZID is read on the transitions of the VTIMEZONE that defines it.
 * A TZID neither known nor defined is refused. Results are kept for the
 * rest of the stream.
 *
 * Preconditions: none.
 *
 * Thread-safety: mutable (the cache); one instance per stream.
 *
 * Side effects: zone() fills the cache.
 *
 * Example:
 *
 *     $zones = Zones::read($root->children('VTIMEZONE'), $budget);
 *     $zones->zone('Eastern Standard Time');
 *
 * References: ADR-005; RFC 5545 §3.2.19, §3.6.5.
 *
 * @internal
 */
final class Zones
{
    /** @var array<string, TimeZone> */
    private array $cache = [];

    /**
     * @param array<string, non-empty-list<Component>> $definitions VTIMEZONE by TZID
     */
    private function __construct(
        private readonly array $definitions,
        private readonly Budget $budget,
    ) {}

    /**
     * @param list<Component> $timezones
     */
    public static function read(array $timezones, Budget $budget): self
    {
        $definitions = [];

        foreach ($timezones as $timezone) {
            $definitions[Values::text($timezone->required('TZID'))][] = $timezone;
        }

        return new self(definitions: $definitions, budget: $budget);
    }

    public function zone(string $tzid): TimeZone
    {
        return $this->cache[$tzid] ??= $this->resolve($tzid);
    }

    private function resolve(string $tzid): TimeZone
    {
        try {
            return TimeZone::named($tzid);
        } catch (InvalidValueException $unknown) {
            return $this->defined($tzid, $this->definitions[$tzid] ?? throw $unknown);
        }
    }

    /**
     * The zone that a stream defines. It may repeat the definition, and two
     * that differ would leave open at what time the events are.
     *
     * @param non-empty-list<Component> $definitions
     */
    private function defined(string $tzid, array $definitions): TimeZone
    {
        $zones = array_map(fn(Component $definition): TimeZone => ZoneReader::read(tzid: $tzid, timezone: $definition, budget: $this->budget), $definitions);

        return array_all($zones, static fn(TimeZone $zone): bool => $zone->equals($zones[0])) ? $zones[0] : throw InvalidPropertyValueException::timeZoneDefinedTwice();
    }
}
