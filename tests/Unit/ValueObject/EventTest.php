<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\ValueObject;

use DateTimeImmutable;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\InvalidEventException;
use KaririCode\Calendar\Exception\InvalidPeriodException;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Conflict;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Event::class)]
#[CoversClass(Occurrence::class)]
#[CoversClass(Calendar::class)]
#[CoversClass(Conflict::class)]
final class EventTest extends TestCase
{
    #[Test]
    public function anEventKeepsWhatItIsGivenAndSaysWhatItIs(): void
    {
        $event = new Event(
            uid: 'standup@example.com',
            start: Ics::at('2026-12-21 09:00'),
            duration: Duration::parse('PT15M'),
            summary: 'Standup',
            description: 'Daily',
            location: 'Room 1',
            status: EventStatus::Confirmed,
            transparency: Transparency::Opaque,
            sequence: 2,
            rule: RecurrenceRule::parse('FREQ=DAILY'),
            stamp: new DateTimeImmutable('2026-12-01T12:00:00Z'),
        );

        self::assertSame('standup@example.com', $event->uid);
        self::assertSame(['Standup', 'Daily', 'Room 1', 2], [$event->summary, $event->description, $event->location, $event->sequence]);
        self::assertFalse($event->isAllDay());
        self::assertTrue($event->isRecurring());
        self::assertFalse($event->isOverride());
        self::assertTrue($event->isBusy());
        self::assertTrue((new Event(uid: 'a', start: Moment::parse('20261225')))->isAllDay());
        self::assertTrue((new Event(uid: 'a', start: Moment::parse('20261225'), additions: [Moment::parse('20261226')]))->isRecurring());
        self::assertFalse((new Event(uid: 'a', start: Moment::parse('20261225')))->isRecurring());
        self::assertTrue((new Event(uid: 'a', start: Moment::parse('20261225'), recurrenceId: Moment::parse('20261224')))->isOverride());
    }

    #[Test]
    public function aTransparentOrCancelledEventTakesNoTime(): void
    {
        $start = Moment::parse('20261225T100000Z');

        self::assertFalse((new Event(uid: 'a', start: $start, transparency: Transparency::Transparent))->isBusy());
        self::assertFalse((new Event(uid: 'a', start: $start, status: EventStatus::Cancelled))->isBusy());
        self::assertTrue((new Event(uid: 'a', start: $start, status: EventStatus::Tentative))->isBusy());
        self::assertTrue((new Event(uid: 'a', start: $start))->isBusy(), 'no STATUS');
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidEvents')]
    public function anEventOutOfTheRulesIsRefused(callable $build, string $reason): void
    {
        $this->expectException(InvalidEventException::class);
        $this->expectExceptionMessage('[CAL_4942] The event is not valid: ' . $reason . '.');

        $build();
    }

    /**
     * @return iterable<string, array{callable(): (Calendar|Event), string}>
     */
    public static function invalidEvents(): iterable
    {
        $start = Moment::parse('20261221T090000Z');
        $date = Moment::parse('20261221');

        yield 'an empty UID' => [static fn(): Event => new Event(uid: '', start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a UID too long' => [static fn(): Event => new Event(uid: str_repeat('é', 1025), start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a UID with a new line' => [static fn(): Event => new Event(uid: "a\nb", start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a UID with a NUL byte' => [static fn(): Event => new Event(uid: "a\0b", start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a UID with DEL' => [static fn(): Event => new Event(uid: "a\x7F", start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a UID that is not UTF-8' => [static fn(): Event => new Event(uid: "a\xFF", start: $start), 'the UID is UTF-8 text of 1 to 1024 characters without control characters'];
        yield 'a SUMMARY that is not UTF-8' => [static fn(): Event => new Event(uid: 'a', start: $start, summary: "caf\xC3"), 'SUMMARY, DESCRIPTION and LOCATION are UTF-8 text'];
        yield 'a LOCATION that is not UTF-8' => [static fn(): Event => new Event(uid: 'a', start: $start, location: "\x80"), 'SUMMARY, DESCRIPTION and LOCATION are UTF-8 text'];
        yield 'a DESCRIPTION that is not UTF-8' => [static fn(): Event => new Event(uid: 'a', start: $start, description: "\xE2\x82"), 'SUMMARY, DESCRIPTION and LOCATION are UTF-8 text'];
        yield 'a character split between SUMMARY and DESCRIPTION' => [static fn(): Event => new Event(uid: 'a', start: $start, summary: "caf\xC3", description: "\xA9 au lait"), 'SUMMARY, DESCRIPTION and LOCATION are UTF-8 text'];
        yield 'a negative SEQUENCE' => [static fn(): Event => new Event(uid: 'a', start: $start, sequence: -1), 'SEQUENCE is not negative'];
        yield 'an end with a duration' => [static fn(): Event => new Event(uid: 'a', start: $start, end: $start, duration: new Duration(seconds: 60)), 'DTEND and DURATION exclude each other'];
        yield 'hours on an all-day event' => [static fn(): Event => new Event(uid: 'a', start: $date, duration: new Duration(days: 1, seconds: 60)), 'an all-day event lasts whole days'];
        yield 'a date end of a timed event' => [static fn(): Event => new Event(uid: 'a', start: $start, end: $date), 'DTEND and DTSTART are both dates, both floating times or both times with a zone'];
        yield 'a floating end of a zoned event' => [static fn(): Event => new Event(uid: 'a', start: $start, end: Moment::parse('20261221T100000')), 'DTEND and DTSTART are both dates, both floating times or both times with a zone'];
        yield 'a timed end of an all-day event' => [static fn(): Event => new Event(uid: 'a', start: $date, end: $start), 'DTEND and DTSTART are both dates, both floating times or both times with a zone'];
        yield 'a floating end of an all-day event' => [static fn(): Event => new Event(uid: 'a', start: $date, end: Moment::parse('20261222T100000')), 'DTEND and DTSTART are both dates, both floating times or both times with a zone'];
        yield 'an end before the start' => [static fn(): Event => new Event(uid: 'a', start: $start, end: Moment::parse('20261221T085959Z')), 'DTEND comes before DTSTART'];
        yield 'a floating end before a floating start' => [static fn(): Event => new Event(uid: 'a', start: Moment::parse('20261221T090000'), end: Moment::parse('20261221T080000')), 'DTEND comes before DTSTART'];
        yield 'a date end before a date start' => [static fn(): Event => new Event(uid: 'a', start: $date, end: Moment::parse('20261220')), 'DTEND comes before DTSTART'];
        yield 'a date RDATE on a timed event' => [static fn(): Event => new Event(uid: 'a', start: $start, additions: [$date]), 'RDATE and DTSTART are both dates or both times'];
        yield 'a timed RDATE on an all-day event' => [static fn(): Event => new Event(uid: 'a', start: $date, additions: [$start]), 'RDATE and DTSTART are both dates or both times'];
        yield 'a timed EXDATE on an all-day event' => [static fn(): Event => new Event(uid: 'a', start: $date, exclusions: [$start]), 'an all-day event excludes dates, not times'];
        yield 'two events with one UID' => [static fn(): Calendar => new Calendar(events: [new Event(uid: 'a', start: $start), new Event(uid: 'a', start: $date)]), 'two events share a UID'];
        yield 'two overrides of one instance' => [static fn(): Calendar => new Calendar(events: [new Event(uid: 'a', start: $start, recurrenceId: $start), new Event(uid: 'a', start: $date, recurrenceId: Ics::at('2026-12-21 04:00'))]), 'two events share a UID and a recurrence id'];
        yield 'an empty PRODID' => [static fn(): Calendar => new Calendar(productId: ''), 'PRODID is UTF-8 text without control characters'];
        yield 'a PRODID with a new line' => [static fn(): Calendar => new Calendar(productId: "a\r\nb"), 'PRODID is UTF-8 text without control characters'];
        yield 'a PRODID that is not UTF-8' => [static fn(): Calendar => new Calendar(productId: "-//\xC3(//EN"), 'PRODID is UTF-8 text without control characters'];
    }

    #[Test]
    public function anEventMayEndWhenItStartsAndMixZonesAndKinds(): void
    {
        $start = Moment::parse('20261221T090000Z');

        self::assertSame($start, (new Event(uid: 'a', start: $start, end: $start))->end);
        self::assertNotNull((new Event(uid: 'a', start: $start, end: Ics::at('2026-12-21 05:00')))->end, 'another zone, a later instant');
        self::assertCount(1, (new Event(uid: 'a', start: $start, additions: [Moment::parse('20261222T090000')]))->additions, 'a floating RDATE on a zoned event');
        self::assertCount(1, (new Event(uid: 'a', start: $start, exclusions: [Moment::parse('20261222')]))->exclusions, 'a date excludes a day of a timed event');
        self::assertSame(1024, mb_strlen((new Event(uid: str_repeat('é', 1024), start: $start))->uid));
        self::assertCount(1, (new Event(uid: 'a', start: $start, exclusions: [Moment::parse('20261222T090000Z')]))->exclusions, 'a time excludes an instance of a timed event');
        self::assertSame(2, (new Event(uid: 'a', start: Moment::parse('20261221'), duration: new Duration(days: 2)))->duration?->days, 'whole days on an all-day event');
        self::assertSame([0, 'Ação, café'], [(new Event(uid: 'a', start: $start))->sequence, (new Event(uid: 'a', start: $start, summary: 'Ação, café'))->summary], 'SEQUENCE starts at 0');
    }

    #[Test]
    public function aCalendarTellsEventsApartByUidAndRecurrenceId(): void
    {
        $start = Moment::parse('20261221T090000');
        $floating = Moment::parse('20261222T090000');
        $utc = Moment::parse('20261222T090000Z');
        $events = [
            new Event(uid: 'a', start: $start),
            new Event(uid: 'a', start: $floating, recurrenceId: $floating),
            new Event(uid: 'a', start: $start, recurrenceId: Moment::parse('20261223T090000')),
            new Event(uid: 'a', start: $utc, recurrenceId: $utc),
            new Event(uid: 'a', start: $utc, recurrenceId: Moment::parse('20261223T090000Z')),
            new Event(uid: 'aw' . $floating->wall, start: $start),
            new Event(uid: 'at' . $utc->timestamp(), start: $start),
        ];
        $calendar = new Calendar(events: $events);
        $extra = new Event(uid: 'b', start: $start);

        self::assertSame($events, $calendar->events, 'one floating and one UTC id of the same digits, two of each kind, and UIDs that spell a key');
        self::assertSame([...$events, $extra], $calendar->with(...['named' => $extra])->events, 'a list, whatever the keys of the events given');
    }

    #[Test]
    public function anOccurrenceIsAStretchOfItsEvent(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20261221T090000Z'));
        $occurrence = new Occurrence(event: $event, start: new DateTimeImmutable('@100'), end: new DateTimeImmutable('@200'));

        self::assertSame(100, $occurrence->period()->seconds());
        self::assertTrue($occurrence->isBusy());
        self::assertNull($occurrence->recurrenceId);
        self::assertFalse((new Occurrence(event: $event, start: new DateTimeImmutable('@100'), end: new DateTimeImmutable('@100')))->isBusy(), 'an instant takes no time');
        self::assertFalse((new Occurrence(event: new Event(uid: 'b', start: Moment::parse('20261221'), transparency: Transparency::Transparent), start: new DateTimeImmutable('@100'), end: new DateTimeImmutable('@200')))->isBusy());

        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('[CAL_4940] The period is not valid: an occurrence ends before it starts.');
        new Occurrence(event: $event, start: new DateTimeImmutable('@200'), end: new DateTimeImmutable('@100'));
    }

    #[Test]
    public function aCalendarSortsItsEventsIntoMastersAndOverrides(): void
    {
        $master = new Event(uid: 'weekly', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=WEEKLY'));
        $moved = new Event(uid: 'weekly', start: Moment::parse('20261229T090000Z'), recurrenceId: Moment::parse('20261228T090000Z'));
        $single = new Event(uid: 'single', start: Moment::parse('20261222'));
        $calendar = (new Calendar(productId: '-//Example//EN'))->with($master, $moved)->with($single);

        self::assertSame([$master, $moved, $single], $calendar->events);
        self::assertSame('-//Example//EN', $calendar->productId);
        self::assertSame([$master, $single], $calendar->masters());
        self::assertSame([$moved], $calendar->overrides('weekly'));
        self::assertSame([], $calendar->overrides('single'));
        self::assertSame(Calendar::PRODUCT_ID, (new Calendar())->productId);
        self::assertCount(2, (new Calendar(events: [$moved, new Event(uid: 'weekly', start: Moment::parse('20270105T090000'), recurrenceId: Moment::parse('20270104T090000'))]))->events, 'floating ids are told apart');
    }

    #[Test]
    public function aConflictNamesBothOccurrencesAndTheTimeTheyShare(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20261221T090000Z'));
        $first = new Occurrence(event: $event, start: new DateTimeImmutable('@100'), end: new DateTimeImmutable('@300'));
        $second = new Occurrence(event: $event, start: new DateTimeImmutable('@200'), end: new DateTimeImmutable('@400'));
        $conflict = new Conflict(first: $first, second: $second, overlap: Period::between(200, 300));

        self::assertSame([$first, $second, 100], [$conflict->first, $conflict->second, $conflict->overlap->seconds()]);
    }
}
