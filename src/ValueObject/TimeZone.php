<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\Exception\UnknownTimeZoneException;

// ── ValueObject: TimeZone ────────────────────────────────────────────
// The rules that turn a wall-clock time into an instant.
// ─────────────────────────────────────────────────────────────────────

/**
 * A time zone as iCalendar uses one: UTC, a floating time that belongs to
 * no zone until a reader places it, a fixed offset, a zone of the IANA
 * database by name, or a zone a stream defines in VTIMEZONE, kept as the
 * list of its transitions. Times are counted in seconds: an instant since
 * the Unix epoch, a wall time as the same count read as if it were UTC.
 * A wall time inside a gap (the hour skipped when clocks move forward)
 * has no instant; one inside an overlap (the hour repeated) has two, and
 * the first is taken (RFC 5545 §3.3.5).
 *
 * Preconditions: an IANA name known to the PHP time zone database; the
 * transitions of a defined zone in ascending order.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\ValueObject\TimeZone;
 *
 * $zone = TimeZone::named('America/Sao_Paulo');
 *
 * assert($zone->offsetAt(1_798_761_600) === -10_800);
 * assert(TimeZone::fixed(3600)->offsetAt(0) === 3600);
 * ```
 *
 * References: ADR-005; RFC 5545 §3.2.19, §3.3.5, §3.6.5.
 *
 * @api
 */
final readonly class TimeZone
{
    private const int KIND_UTC = 0;

    private const int KIND_FLOATING = 1;

    private const int KIND_FIXED = 2;

    private const int KIND_NAMED = 3;

    private const int KIND_DEFINED = 4;

    /** The largest offset iCalendar can write: 23:59:59 (RFC 5545 §3.3.14). */
    private const int MAX_OFFSET = 86399;

    private const int DAY = 86400;

    /**
     * @param list<array{int, int}> $transitions instant and the offset in force from it
     */
    private function __construct(
        public string $id,
        private int $kind,
        private int $offset,
        private array $transitions,
        private ?DateTimeZone $database,
    ) {}

    public static function utc(): self
    {
        return new self(id: 'UTC', kind: self::KIND_UTC, offset: 0, transitions: [], database: null);
    }

    /** No zone: the time is read on whatever clock the reader keeps (RFC 5545 §3.3.5, form #1). */
    public static function floating(): self
    {
        return new self(id: '', kind: self::KIND_FLOATING, offset: 0, transitions: [], database: null);
    }

    /** A zone of the IANA database, matched without regard to case. */
    public static function named(string $id): self
    {
        $canonical = self::canonical($id);

        if ($canonical === null || $canonical === '') {
            throw UnknownTimeZoneException::notInDatabase($id);
        }

        return new self(id: $canonical, kind: self::KIND_NAMED, offset: 0, transitions: [], database: new DateTimeZone($canonical));
    }

    /** A constant offset east of UTC, in seconds. */
    public static function fixed(int $offset): self
    {
        if (abs($offset) > self::MAX_OFFSET) {
            throw UnknownTimeZoneException::offsetOutOfRange($offset);
        }

        return new self(id: 'UTC' . self::formatOffset($offset), kind: self::KIND_FIXED, offset: $offset, transitions: [], database: null);
    }

    /**
     * A zone a stream defines: the offset before its first transition and
     * each transition as the instant it happens and the offset from then on.
     *
     * @param list<array{int, int}> $transitions in ascending order of instant
     */
    public static function defined(string $id, int $initialOffset, array $transitions): self
    {
        if (!mb_check_encoding($id, 'UTF-8')) {
            throw UnknownTimeZoneException::idNotUtf8();
        }

        $previous = PHP_INT_MIN;

        foreach ([[PHP_INT_MIN, $initialOffset], ...$transitions] as [$instant, $offset]) {
            if (abs($offset) > self::MAX_OFFSET) {
                throw UnknownTimeZoneException::definedOffsetOutOfRange($id);
            }

            if ($instant < $previous) {
                throw UnknownTimeZoneException::transitionsOutOfOrder($id);
            }

            $previous = $instant;
        }

        return new self(id: $id, kind: self::KIND_DEFINED, offset: $initialOffset, transitions: $transitions, database: null);
    }

    /** The zone of a PHP DateTimeZone: UTC, an IANA name, or a fixed offset for offsets and abbreviations. */
    public static function of(DateTimeZone $zone): self
    {
        $name = $zone->getName();

        if (in_array(needle: $name, haystack: ['UTC', 'Z', '+00:00'], strict: true)) {
            return self::utc();
        }

        return self::canonical($name) === null ? self::fixed($zone->getOffset(new DateTimeImmutable('@0'))) : self::named($name);
    }

    public function isFloating(): bool
    {
        return $this->kind === self::KIND_FLOATING;
    }

    public function isUtc(): bool
    {
        return $this->kind === self::KIND_UTC;
    }

    /** True for a zone that iCalendar names with TZID and describes in VTIMEZONE. */
    public function hasRules(): bool
    {
        return $this->kind >= self::KIND_FIXED;
    }

    /** True for a zone that only a stream or the caller defines: PHP knows nothing of it. */
    public function isDefined(): bool
    {
        return $this->kind === self::KIND_DEFINED;
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->id === $other->id && $this->offset === $other->offset && $this->transitions === $other->transitions;
    }

    /** The offset in force at an instant, in seconds east of UTC. */
    public function offsetAt(int $instant): int
    {
        if ($this->database !== null) {
            return $this->database->getOffset(new DateTimeImmutable('@' . $instant));
        }

        return $this->kind === self::KIND_DEFINED ? $this->definedOffset($instant) : $this->offset;
    }

    /** The wall time of an instant. */
    public function wall(int $instant): int
    {
        return $instant + $this->offsetAt($instant);
    }

    /** The instant of a wall time: the first of two in an overlap, null inside a gap. */
    public function instant(int $wall): ?int
    {
        [$before, $after] = [$this->offsetAt($wall - self::DAY), $this->offsetAt($wall + self::DAY)];

        foreach ($before === $after ? [$before] : [max($before, $after), min($before, $after)] as $offset) { // the greater offset gives the earlier instant
            if ($this->offsetAt($wall - $offset) === $offset) {
                return $wall - $offset;
            }
        }

        return null;
    }

    /** As instant(), with a wall time inside a gap read on the offset before it (RFC 5545 §3.3.5). */
    public function lenientInstant(int $wall): int
    {
        return $this->instant($wall) ?? $wall - $this->offsetAt($wall - self::DAY);
    }

    /** The instant as a DateTimeImmutable on this zone's clock; a fixed offset for zones PHP cannot name. */
    public function dateTime(int $instant): DateTimeImmutable
    {
        $moment = new DateTimeImmutable('@' . $instant);

        if ($this->database !== null) {
            return $moment->setTimezone($this->database);
        }

        $offset = self::formatOffset($this->offsetAt($instant));

        return $moment->setTimezone(new DateTimeZone($offset === '' ? 'UTC' : $offset));
    }

    /**
     * Every change of offset from one instant to another: the instant, the
     * offset before it and the offset after.
     *
     * @return list<array{int, int, int}>
     */
    public function transitions(int $from, int $until): array
    {
        $found = [];
        $before = $this->offsetAt($from - 1);

        foreach ($this->changes($from, $until) as $instant) {
            $after = $this->offsetAt($instant);

            if ($after !== $before) {
                $found[] = [$instant, $before, $after];
                $before = $after;
            }
        }

        return $found;
    }

    /**
     * Instants where the offset may change.
     *
     * @return array<int>
     */
    private function changes(int $from, int $until): array
    {
        $instants = [];

        if ($this->database !== null) {
            $transitions = $this->database->getTransitions($from, $until);

            foreach ($transitions === false ? [] : $transitions as $transition) {
                $instants[] = $transition['ts'];
            }
        } else {
            $instants = array_column($this->transitions, 0);
        }

        return array_filter($instants, static fn(int $instant): bool => $instant >= $from && $instant <= $until);
    }

    private function definedOffset(int $instant): int
    {
        $low = 0;
        $high = count($this->transitions) - 1;
        $offset = $this->offset;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);

            if ($this->transitions[$middle][0] <= $instant) {
                $offset = $this->transitions[$middle][1];
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $offset;
    }

    private static function canonical(string $id): ?string
    {
        $lower = strtolower($id);

        foreach (DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC) as $known) {
            if (strtolower($known) === $lower) {
                return $known;
            }
        }

        return null;
    }

    private static function formatOffset(int $offset): string
    {
        $magnitude = abs($offset);
        $rest = gmdate('s', $magnitude);

        return ($offset < 0 ? '-' : '+') . gmdate('H:i', $magnitude) . ($rest === '00' ? '' : ':' . $rest);
    }
}
