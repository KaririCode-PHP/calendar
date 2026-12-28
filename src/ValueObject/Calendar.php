<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Exception\InvalidEventException;

// ── ValueObject: Calendar ────────────────────────────────────────────
// A VCALENDAR: the events of one iCalendar object.
// ─────────────────────────────────────────────────────────────────────

/**
 * The events of an iCalendar object and the product that wrote it. An
 * event's UID names it once; the overrides of a recurring event share its
 * UID, each with its own recurrence id. The constructor refuses two events
 * with the same UID and recurrence id.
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
 * use KaririCode\Calendar\ValueObject\Calendar;
 * use KaririCode\Calendar\ValueObject\Duration;
 * use KaririCode\Calendar\ValueObject\Event;
 * use KaririCode\Calendar\ValueObject\Moment;
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 * use KaririCode\Calendar\ValueObject\TimeZone;
 *
 * $start = Moment::parse('20261221T090000', TimeZone::named('America/Sao_Paulo'));
 * $standup = new Event('standup@example.com', $start, duration: Duration::parse('PT15M'),
 *     summary: 'Stand-up', rule: RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO,WE,FR'));
 * $retro = new Event('retro@example.com', Moment::parse('20261223T180000Z'));
 * $calendar = new Calendar([$standup])->with($retro);
 *
 * assert(count($calendar->events) === 2 && count($calendar->masters()) === 2);
 * assert($calendar->overrides('standup@example.com') === []);
 * ```
 *
 * References: ADR-003; RFC 5545 §3.4, §3.6, §3.8.4.7.
 *
 * @api
 */
final readonly class Calendar
{
    public const string PRODUCT_ID = '-//KaririCode//Calendar 1.0//EN';

    /**
     * @param list<Event> $events
     */
    public function __construct(
        public array $events = [],
        public string $productId = self::PRODUCT_ID,
    ) {
        if ($productId === '' || preg_match('/[\x00-\x1F\x7F]/u', $productId) !== 0) {
            throw InvalidEventException::productIdNotText();
        }

        $keys = array_map(self::key(...), $events);
        $repeated = array_key_first(array_diff_key($keys, array_unique($keys)));

        if ($repeated !== null) {
            $event = $events[$repeated];

            throw $event->isOverride() ? InvalidEventException::sharedRecurrence($event->uid) : InvalidEventException::sharedUid($event->uid);
        }
    }

    public function with(Event ...$events): self
    {
        return new self(events: [...$this->events, ...array_values($events)], productId: $this->productId);
    }

    /**
     * The events that are not overrides.
     *
     * @return list<Event>
     */
    public function masters(): array
    {
        return array_values(array_filter($this->events, static fn(Event $event): bool => !$event->isOverride()));
    }

    /**
     * The overrides of the recurring event with this UID.
     *
     * @return list<Event>
     */
    public function overrides(string $uid): array
    {
        return array_values(array_filter($this->events, static fn(Event $event): bool => $event->isOverride() && $event->uid === $uid));
    }

    private static function key(Event $event): string
    {
        $id = $event->recurrenceId;

        return $event->uid . "\x00" . ($id === null ? '' : ($id->isFloating() ? 'w' . $id->wall : 't' . $id->timestamp()));
    }
}
