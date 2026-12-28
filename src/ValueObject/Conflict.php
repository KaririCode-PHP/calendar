<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

// ── ValueObject: Conflict ────────────────────────────────────────────
// Two busy occurrences that share time.
// ─────────────────────────────────────────────────────────────────────

/**
 * A double booking: two busy occurrences and the time they share. The
 * first starts no later than the second.
 *
 * Preconditions: none; Availability builds conflicts.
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
 * use KaririCode\Calendar\ValueObject\Calendar;
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\Period;
 *
 * $review = new Event('review@example.com', Moment::parse('20261221T100000Z'),
 *     duration: Duration::parse('PT1H'));
 * $call = new Event('call@example.com', Moment::parse('20261221T103000Z'),
 *     duration: Duration::parse('PT1H'));
 * $morning = new Period(
 *     new DateTimeImmutable('2026-12-21T09:00:00Z'),
 *     new DateTimeImmutable('2026-12-21T12:00:00Z'),
 * );
 * $occurrences = new Expander()->occurrences(new Calendar([$review, $call]), $morning);
 * [$conflict] = new Availability()->conflicts($occurrences);
 *
 * assert($conflict->first->event->uid === 'review@example.com');
 * assert($conflict->overlap->seconds() === 1800);
 * ```
 *
 * References: ADR-004.
 *
 * @api
 */
final readonly class Conflict
{
    public function __construct(
        public Occurrence $first,
        public Occurrence $second,
        public Period $overlap,
    ) {}
}
