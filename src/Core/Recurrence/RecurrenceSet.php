<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use Generator;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;

// ── Core: RecurrenceSet ──────────────────────────────────────────────
// The instances of one event that fall in a window.
// ─────────────────────────────────────────────────────────────────────

/**
 * The recurrence set of RFC 5545 §3.8.5.3: DTSTART, always the first
 * instance and counted by COUNT; the instances of RRULE after it; the
 * dates of RDATE; less the dates of EXDATE and the recurrence ids the
 * caller sets aside for overrides. A wall time the rule produces inside a
 * gap of the zone is ignored and not counted ("Such recurrence instances
 * MUST be ignored and MUST NOT be counted"); DTSTART or an RDATE inside a
 * gap is read on the offset before it. An instance is in the window when
 * it shares time with it; an instance of no length when it falls inside
 * the window, and a window of no length takes the instances it falls
 * inside. Without COUNT the walk starts near the window instead of at
 * DTSTART.
 *
 * Preconditions: $clock is the event's zone, or the zone floating times
 * and dates are read on.
 *
 * Thread-safety: immutable.
 *
 * Side effects: spends the budget.
 *
 * Example:
 *
 *     $instances = (new RecurrenceSet($event, $clock))->within($from, $to, [], $budget);
 *
 * References: ADR-002; RFC 5545 §3.3.10, §3.8.5.1, §3.8.5.2, §3.8.5.3.
 *
 * @internal
 */
final readonly class RecurrenceSet
{
    private Length $length;

    public function __construct(
        private Event $event,
        private TimeZone $clock,
    ) {
        $this->length = Length::of($event);
    }

    /**
     * The instances that share time with [$from, $to): start, end and
     * recurrence id, by start.
     *
     * @param list<Moment> $setAside recurrence ids that overrides replace
     *
     * @return list<array{int, int, Moment}>
     */
    public function within(int $from, int $to, array $setAside, Budget $budget): array
    {
        $excluded = Exclusions::of([...$this->event->exclusions, ...$setAside], $this->clock);
        $found = [];
        $last = null;

        foreach (self::merge($this->rule(from: $from, to: $to, budget: $budget), $this->additions()) as [$wall, $instant, $id]) {
            if ($instant > $to || ($instant === $to && $to > $from)) {
                break;
            }

            $end = $this->length->end(wall: $wall, instant: $instant, clock: $this->clock);

            if ($instant === $last || !self::meets(start: $instant, end: $end, window: [$from, $to]) || $excluded->holds($wall, $instant)) {
                continue;
            }

            $budget->take();
            $found[] = [$instant, $end, $id];
            $last = $instant;
        }

        return $found;
    }

    /**
     * The one instance of an override: its own start and length, whatever
     * rule it carries.
     *
     * @return list<array{int, int, Moment}>
     */
    public function single(int $from, int $to, Budget $budget): array
    {
        $start = $this->event->start;
        $instant = $this->clock->lenientInstant($start->wall);
        $end = $this->length->end(wall: $start->wall, instant: $instant, clock: $this->clock);

        if (!self::meets(start: $instant, end: $end, window: [$from, $to])) {
            return [];
        }

        $budget->take();

        return [[$instant, $end, $this->event->recurrenceId ?? $start]];
    }

    /**
     * DTSTART, then the instances of the rule.
     *
     * @return Generator<int, array{int, int, Moment}, mixed, void>
     */
    private function rule(int $from, int $to, Budget $budget): Generator
    {
        $start = $this->event->start;
        yield [$start->wall, $this->clock->lenientInstant($start->wall), $start];
        $rule = $this->event->rule;

        if ($rule === null) {
            return;
        }

        $bound = Bound::of(until: $rule->until, start: $start, clock: $this->clock);
        $walker = new Walker(Plan::compile($rule, $start->wall));
        $target = $rule->count === null ? $this->clock->wall($from) - $this->length->bound() - Civil::DAY : $start->wall;
        $last = min($this->clock->wall($to) + Civil::DAY, $bound->lastWall);
        $counted = 1;

        foreach ($walker->walls(cursor: $walker->near($start->wall, $target), startWall: $start->wall, endWall: $last, budget: $budget) as $wall) {
            $instant = $start->isDate ? $this->clock->lenientInstant($wall) : $this->clock->instant($wall);

            if ($wall === $start->wall || $instant === null) {
                continue;
            }

            if (!$bound->admits($wall, $instant) || ($rule->count !== null && $counted >= $rule->count)) {
                return;
            }

            ++$counted;
            yield [$wall, $instant, $this->identify($wall)];
        }
    }

    /**
     * The RDATE instances, by instant.
     *
     * @return list<array{int, int, Moment}>
     */
    private function additions(): array
    {
        $found = [];

        foreach ($this->event->additions as $addition) {
            if ($addition->isFloating()) {
                $found[] = [$addition->wall, $this->clock->lenientInstant($addition->wall), $addition];
            } else {
                $instant = $addition->timestamp();
                $found[] = [$this->clock->wall($instant), $instant, $addition];
            }
        }

        usort($found, static fn(array $first, array $second): int => $first[1] <=> $second[1]);

        return $found;
    }

    /** The recurrence id of an instance of the rule: its start before any override. */
    private function identify(int $wall): Moment
    {
        $start = $this->event->start;

        return $start->isDate ? Moment::onDay(Civil::dayOf($wall)) : Moment::local($wall, $start->zone);
    }

    /**
     * True when an instance and the window share time; a period of no
     * length meets the other when it falls inside it.
     *
     * @param array{int, int} $window
     */
    private static function meets(int $start, int $end, array $window): bool
    {
        [$from, $to] = $window;

        return match (true) {
            $from === $to && $start === $end => $start === $from,
            $from === $to => $start <= $from && $from < $end,
            $start === $end => $from <= $start && $start < $to,
            default => $start < $to && $end > $from,
        };
    }

    /**
     * Two streams ordered by instant, merged.
     *
     * @param Generator<int, array{int, int, Moment}, mixed, void> $rule
     * @param list<array{int, int, Moment}> $additions
     *
     * @return Generator<int, array{int, int, Moment}, mixed, void>
     */
    private static function merge(Generator $rule, array $additions): Generator
    {
        $index = 0;

        foreach ($rule as $instance) {
            while (isset($additions[$index]) && $additions[$index][1] < $instance[1]) {
                yield $additions[$index++];
            }

            yield $instance;
        }

        yield from array_slice($additions, $index);
    }
}
