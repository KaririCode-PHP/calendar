<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use DateTimeImmutable;
use DateTimeInterface;
use KaririCode\Calendar\Exception\InvalidPeriodException;

// ── ValueObject: Period ──────────────────────────────────────────────
// A stretch of the time line, from its start up to its end.
// ─────────────────────────────────────────────────────────────────────

/**
 * Two instants: the start belongs to the period and the end does not, so
 * a meeting from 9:00 to 10:00 and one from 10:00 to 11:00 do not overlap.
 * A period of no length is an instant; it lies inside a period when it
 * falls on or after the start and before the end.
 *
 * Preconditions: the end does not come before the start.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\ValueObject\Period;
 *
 * $nine = new DateTimeImmutable('2026-12-21T09:00:00Z');
 * $first = new Period($nine, $nine->modify('+1 hour'));
 * $second = new Period($first->end, $first->end->modify('+1 hour'));
 *
 * assert($first->seconds() === 3600);
 * assert(!$first->overlaps($second) && !$first->contains($first->end));
 * ```
 *
 * References: ADR-004; RFC 5545 §3.3.9.
 *
 * @api
 */
final readonly class Period
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    public function __construct(DateTimeInterface $start, DateTimeInterface $end)
    {
        if ($end < $start) {
            throw InvalidPeriodException::endsBeforeStart();
        }

        $this->start = DateTimeImmutable::createFromInterface($start);
        $this->end = DateTimeImmutable::createFromInterface($end);
    }

    /** A period between two Unix timestamps, on UTC. */
    public static function between(int $start, int $end): self
    {
        return new self(new DateTimeImmutable('@' . $start), new DateTimeImmutable('@' . $end));
    }

    public function seconds(): int
    {
        return $this->end->getTimestamp() - $this->start->getTimestamp();
    }

    public function isEmpty(): bool
    {
        return $this->seconds() === 0;
    }

    public function contains(DateTimeInterface $instant): bool
    {
        return $instant >= $this->start && $instant < $this->end;
    }

    /** True when the two share time; an instant overlaps a period it lies inside. */
    public function overlaps(self $other): bool
    {
        if ($this->isEmpty() || $other->isEmpty()) {
            return $this->start == $other->start || $this->contains($other->start) || $other->contains($this->start);
        }

        return $this->start < $other->end && $other->start < $this->end;
    }

    /** The time both periods share, or null when they share none. */
    public function intersection(self $other): ?self
    {
        $start = max($this->start, $other->start);
        $end = min($this->end, $other->end);

        return $start < $end ? new self($start, $end) : null;
    }
}
