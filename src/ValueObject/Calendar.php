<?php

declare(strict_types=1);

namespace KaririCode\Calendar\ValueObject;

use KaririCode\Calendar\Exception\InvalidValueException;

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
 *     $calendar = new Calendar(events: [$standup, $review]);
 *     $calendar->with($retro)->events; // the three events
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
            throw InvalidValueException::invalidEvent('PRODID is UTF-8 text without control characters');
        }

        $keys = array_map(self::key(...), $events);
        $repeated = array_key_first(array_diff_key($keys, array_unique($keys)));

        if ($repeated !== null) {
            $event = $events[$repeated];

            throw InvalidValueException::invalidEvent('two events share the UID ' . $event->uid . ($event->isOverride() ? ' and the recurrence id' : ''));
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
