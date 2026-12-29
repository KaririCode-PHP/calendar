<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Core\Recurrence\RecurrenceSet;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: Expander ───────────────────────────────────────────────────
// The occurrences of a calendar in a window of time.
// ─────────────────────────────────────────────────────────────────────

/**
 * Answers which events happen in a window of time, such as the week that a
 * calendar shows: expands events into occurrences. Each recurring event gives the
 * instances of its recurrence set (DTSTART, RRULE, RDATE, less EXDATE)
 * that share time with the window; an override (an event with a
 * recurrence id) takes the place of the instance it names and keeps its
 * own start and length, and an override whose recurring event is absent
 * stands alone. Rules walk on the wall clock of the event's zone;
 * floating times and dates are read on $floatingIn, UTC when none is
 * given. The occurrences come out by start. An expansion that would
 * return more than maxOccurrences occurrences, or walk more than maxSteps
 * steps, stops with an ExpansionLimitException.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; each call has a budget of its own.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Core\Expander;
 * use KaririCode\Calendar\ValueObject\Calendar;
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\Period;
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 * use KaririCode\Calendar\ValueObject\TimeZone;
 *
 * $start = Moment::parse('20261221T090000', TimeZone::named('America/Sao_Paulo'));
 * $standup = new Event('standup@example.com', $start, duration: Duration::parse('PT15M'),
 *     summary: 'Stand-up', rule: RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO,WE,FR'));
 * $week = new Period(
 *     new DateTimeImmutable('2026-12-21T00:00:00-03:00'),
 *     new DateTimeImmutable('2026-12-28T00:00:00-03:00'),
 * );
 * $occurrences = new Expander()->occurrences(new Calendar([$standup]), $week);
 *
 * assert(count($occurrences) === 3 && $occurrences[1]->start->format('D H:i') === 'Wed 09:00');
 * ```
 *
 * References: ADR-002; ADR-005; RFC 5545 §3.8.4.4, §3.8.5.3.
 *
 * @api
 */
final readonly class Expander
{
    public function __construct(private CalendarLimits $limits = new CalendarLimits()) {}

    /**
     * @return list<Occurrence>
     */
    public function occurrences(Calendar $calendar, Period $window, ?TimeZone $floatingIn = null): array
    {
        $budget = $this->budget();
        $overridden = self::overridden($calendar);
        $found = [];

        foreach ($calendar->events as $event) {
            $found[] = $this->instances(event: $event, view: [$window, $floatingIn], setAside: $overridden[$event->uid] ?? [], budget: $budget);
        }

        return self::sorted(array_merge(...$found));
    }

    /**
     * The occurrences of one event, overrides aside.
     *
     * @return list<Occurrence>
     */
    public function expand(Event $event, Period $window, ?TimeZone $floatingIn = null): array
    {
        return self::sorted($this->instances(event: $event, view: [$window, $floatingIn], setAside: [], budget: $this->budget()));
    }

    /**
     * @param array{Period, ?TimeZone} $view the window and the zone of floating times
     * @param list<Moment> $setAside
     *
     * @return list<Occurrence>
     */
    private function instances(Event $event, array $view, array $setAside, Budget $budget): array
    {
        [$window, $floatingIn] = $view;
        $clock = $event->start->isFloating() ? $floatingIn ?? TimeZone::utc() : $event->start->zone;
        $set = new RecurrenceSet($event, $clock);
        [$from, $to] = [$window->start->getTimestamp(), $window->end->getTimestamp()];
        $instances = $event->isOverride() ? $set->single(from: $from, to: $to, budget: $budget) : $set->within(from: $from, to: $to, setAside: $setAside, budget: $budget);
        $recurring = $event->isRecurring() || $event->isOverride();

        return array_map(static fn(array $instance): Occurrence => new Occurrence(
            event: $event,
            start: $clock->dateTime($instance[0]),
            end: $clock->dateTime($instance[1]),
            recurrenceId: $recurring ? $instance[2] : null,
        ), $instances);
    }

    private function budget(): Budget
    {
        return new Budget(steps: $this->limits->maxSteps, occurrences: $this->limits->maxOccurrences);
    }

    /**
     * The recurrence ids each UID's overrides replace, for the UIDs that
     * have an event to override.
     *
     * @return array<string, list<Moment>>
     */
    private static function overridden(Calendar $calendar): array
    {
        $masters = array_fill_keys(array_map(static fn(Event $event): string => $event->uid, $calendar->masters()), true);
        $ids = [];

        foreach ($calendar->events as $event) {
            if ($event->recurrenceId !== null && isset($masters[$event->uid])) {
                $ids[$event->uid][] = $event->recurrenceId;
            }
        }

        return $ids;
    }

    /**
     * @param list<Occurrence> $occurrences
     *
     * @return list<Occurrence>
     */
    private static function sorted(array $occurrences): array
    {
        usort($occurrences, static fn(Occurrence $first, Occurrence $second): int => [$first->start, $first->end, $first->event->uid] <=> [$second->start, $second->end, $second->event->uid]);

        return $occurrences;
    }
}
