<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Recurrence\Bound;
use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Core\Recurrence\Exclusions;
use KaririCode\Calendar\Core\Recurrence\Length;
use KaririCode\Calendar\Core\Recurrence\RecurrenceSet;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Expander::class)]
#[CoversClass(RecurrenceSet::class)]
#[CoversClass(Length::class)]
#[CoversClass(Bound::class)]
#[CoversClass(Exclusions::class)]
#[CoversClass(Budget::class)]
final class ExpanderTest extends TestCase
{
    #[Test]
    public function anOverrideTakesThePlaceOfTheInstanceItNames(): void
    {
        $weekly = new Event(uid: 'sync', start: Ics::at('2026-11-02 09:00'), duration: Duration::parse('PT30M'), summary: 'Sync', rule: RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4'));
        $moved = new Event(uid: 'sync', start: Ics::at('2026-11-10 14:00'), duration: Duration::parse('PT1H'), summary: 'Sync (moved)', recurrenceId: Ics::at('2026-11-09 09:00'));
        $occurrences = (new Expander())->occurrences(new Calendar(events: [$moved, $weekly]), Ics::window('2026-11-01', '2026-12-01'));

        self::assertSame(
            ['2026-11-02 09:00 Sync', '2026-11-10 14:00 Sync (moved)', '2026-11-16 09:00 Sync', '2026-11-23 09:00 Sync'],
            self::starts($occurrences, 'Y-m-d H:i'),
        );
        self::assertSame('20261109T090000', $occurrences[1]->recurrenceId?->format());
        self::assertSame(3600, $occurrences[1]->period()->seconds(), 'the override keeps its own length');
        self::assertSame('20261116T090000', $occurrences[2]->recurrenceId?->format());
        self::assertCount(4, (new Expander())->expand($weekly, Ics::window('2026-11-01', '2026-12-01')), 'expand() leaves overrides aside');
    }

    #[Test]
    public function theOverridesOfEachRecurringEventSetAsideItsOwnInstances(): void
    {
        $calendar = new Calendar(events: [
            new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=3')),
            new Event(uid: 'a', start: Moment::parse('20261222T150000Z'), recurrenceId: Moment::parse('20261222T090000Z')),
            new Event(uid: 'b', start: Moment::parse('20261221T100000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=3')),
            new Event(uid: 'b', start: Moment::parse('20261223T160000Z'), recurrenceId: Moment::parse('20261223T100000Z')),
        ]);

        self::assertSame(
            ['21 09:00 a', '21 10:00 b', '22 10:00 b', '22 15:00 a', '23 09:00 a', '23 16:00 b'],
            array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format('d H:i ') . $occurrence->event->uid, (new Expander())->occurrences($calendar, Ics::window('2026-12-21', '2026-12-24'))),
        );
    }

    #[Test]
    public function anOverrideMovedOutOfTheWindowTakesItsInstanceWithIt(): void
    {
        $weekly = new Event(uid: 'sync', start: Ics::at('2026-11-02 09:00'), rule: RecurrenceRule::parse('FREQ=WEEKLY'));
        $moved = new Event(uid: 'sync', start: Ics::at('2026-12-15 09:00'), recurrenceId: Ics::at('2026-11-09 09:00'));
        $cancelled = new Event(uid: 'sync', start: Ics::at('2026-11-16 09:00'), status: EventStatus::Cancelled, recurrenceId: Ics::at('2026-11-16 09:00'));
        $occurrences = (new Expander())->occurrences(new Calendar(events: [$weekly, $moved, $cancelled]), Ics::window('2026-11-01', '2026-11-20'));

        self::assertSame(['2026-11-02 09:00 ', '2026-11-16 09:00 '], self::starts($occurrences, 'Y-m-d H:i'));
        self::assertSame(EventStatus::Cancelled, $occurrences[1]->event->status, 'a cancelled override stays, marked cancelled');
        self::assertFalse($occurrences[1]->isBusy());
    }

    #[Test]
    public function anOverrideWithoutItsRecurringEventStandsAlone(): void
    {
        $orphan = new Event(uid: 'only-one', start: Ics::at('2026-11-10 14:00'), recurrenceId: Ics::at('2026-11-09 09:00'), rule: RecurrenceRule::parse('FREQ=DAILY'));
        $occurrences = (new Expander())->occurrences(new Calendar(events: [$orphan]), Ics::window('2026-11-01', '2026-12-01'));

        self::assertSame(['2026-11-10 14:00 '], self::starts($occurrences, 'Y-m-d H:i'), 'once: an override does not recur');
        self::assertSame('20261109T090000', $occurrences[0]->recurrenceId?->format());
        self::assertSame([], (new Expander())->occurrences(new Calendar(events: [$orphan]), Ics::window('2026-12-01', '2027-01-01')));
    }

    #[Test]
    public function aSingleEventHasNoRecurrenceId(): void
    {
        $single = new Event(uid: 'once', start: Moment::parse('20261221T120000Z'), end: Moment::parse('20261221T130000Z'));
        $occurrences = (new Expander())->expand($single, Ics::window('2026-12-21', '2026-12-22'));

        self::assertCount(1, $occurrences);
        self::assertNull($occurrences[0]->recurrenceId);
        self::assertSame('2026-12-21T12:00:00+00:00', $occurrences[0]->start->format(DATE_ATOM));
        self::assertSame('2026-12-21T13:00:00+00:00', $occurrences[0]->end->format(DATE_ATOM));
    }

    #[Test]
    public function floatingTimesAndDatesAreReadOnTheZoneTheCallerNames(): void
    {
        $floating = new Event(uid: 'lunch', start: Moment::parse('20261221T120000'), duration: Duration::parse('PT1H'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=2'));
        $birthday = new Event(uid: 'birthday', start: Moment::parse('20261222'), rule: RecurrenceRule::parse('FREQ=YEARLY'));
        $calendar = new Calendar(events: [$floating, $birthday]);
        $sao = TimeZone::named('America/Sao_Paulo');

        self::assertSame(
            ['2026-12-21T12:00:00-03:00 ', '2026-12-22T00:00:00-03:00 ', '2026-12-22T12:00:00-03:00 '],
            self::starts((new Expander())->occurrences($calendar, Ics::window('2026-12-20', '2026-12-31', 'America/Sao_Paulo'), $sao), DATE_ATOM),
        );
        self::assertSame(
            ['2026-12-21T12:00:00+00:00 ', '2026-12-22T00:00:00+00:00 ', '2026-12-22T12:00:00+00:00 '],
            self::starts((new Expander())->occurrences($calendar, Ics::window('2026-12-20', '2026-12-31')), DATE_ATOM),
            'UTC when no zone is named',
        );
        $days = (new Expander())->expand($birthday, Ics::window('2026-12-22', '2026-12-23'), $sao);
        self::assertSame('2026-12-23T00:00:00-03:00', $days[0]->end->format(DATE_ATOM), 'an all-day event lasts one day');
        self::assertSame('20261222', $days[0]->recurrenceId?->format());
    }

    #[Test]
    public function anInstanceInAGapIsIgnoredAndNotCountedWhileDtstartInAGapIsKept(): void
    {
        $daily = new Event(uid: 'night', start: Ics::at('2026-03-06 02:30'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=4'));
        $times = self::starts((new Expander())->expand($daily, Ics::window('2026-03-01', '2026-04-01')), DATE_ATOM);

        self::assertSame(['2026-03-06T02:30:00-05:00 ', '2026-03-07T02:30:00-05:00 ', '2026-03-09T02:30:00-04:00 ', '2026-03-10T02:30:00-04:00 '], $times, 'no 2026-03-08 02:30 in New York');

        $inGap = new Event(uid: 'gap', start: Moment::parse('20260308T023000', TimeZone::named('America/New_York')), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=2'));
        self::assertSame(['2026-03-08T03:30:00-04:00 ', '2026-03-09T02:30:00-04:00 '], self::starts((new Expander())->expand($inGap, Ics::window('2026-03-01', '2026-04-01')), DATE_ATOM), 'DTSTART on the offset before the gap');
    }

    #[Test]
    public function anInstanceInAnOverlapTakesTheFirstOfItsTwoInstants(): void
    {
        $daily = new Event(uid: 'night', start: Ics::at('2026-10-31 01:30'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=3'));

        self::assertSame(['2026-10-31T01:30:00-04:00 ', '2026-11-01T01:30:00-04:00 ', '2026-11-02T01:30:00-05:00 '], self::starts((new Expander())->expand($daily, Ics::window('2026-10-01', '2026-12-01')), DATE_ATOM));
    }

    #[Test]
    public function aNominalDurationEndsAtTheSameWallClockWhileAnExactOneKeepsItsSeconds(): void
    {
        $nominal = new Event(uid: 'a', start: Ics::at('2026-03-07 12:00'), duration: Duration::parse('P1D'));
        $exact = new Event(uid: 'b', start: Ics::at('2026-03-07 12:00'), end: Ics::at('2026-03-08 12:00'), rule: RecurrenceRule::parse('FREQ=WEEKLY;COUNT=2'));
        $window = Ics::window('2026-03-01', '2026-04-01');

        self::assertSame('2026-03-08T12:00:00-04:00', (new Expander())->expand($nominal, $window)[0]->end->format(DATE_ATOM), '23 hours on the day clocks move');
        $weeks = (new Expander())->expand($exact, $window);
        self::assertSame(['2026-03-08T12:00:00-04:00', '2026-03-15T11:00:00-04:00'], [$weeks[0]->end->format(DATE_ATOM), $weeks[1]->end->format(DATE_ATOM)]);
        self::assertSame(82800, $weeks[1]->period()->seconds(), 'every instance keeps the exact length of the first, 23 hours');
        $floating = new Event(uid: 'c', start: Moment::parse('20260307T120000'), end: Moment::parse('20260307T133000'));
        self::assertSame(5400, (new Expander())->expand($floating, $window)[0]->period()->seconds());
        $days = new Event(uid: 'd', start: Moment::parse('20260307'), end: Moment::parse('20260310'));
        self::assertSame('2026-03-10T00:00:00-04:00', (new Expander())->expand($days, $window, TimeZone::named('America/New_York'))[0]->end->format(DATE_ATOM));
    }

    #[Test]
    public function dtstartCountsAsTheFirstInstanceEvenWhenTheRuleWouldNotGiveIt(): void
    {
        $event = new Event(uid: 'a', start: Ics::at('2026-12-01 09:00'), rule: RecurrenceRule::parse('FREQ=MONTHLY;BYDAY=1FR;COUNT=3'));

        self::assertSame(['2026-12-01 ', '2026-12-04 ', '2027-01-01 '], self::starts((new Expander())->expand($event, Ics::window('2026-01-01', '2028-01-01')), 'Y-m-d'));
    }

    #[Test]
    public function additionsJoinAndExclusionsLeaveTheSet(): void
    {
        $event = new Event(
            uid: 'a',
            start: Ics::at('2026-12-07 09:00'),
            rule: RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4'),
            additions: [Moment::parse('20261210T140000Z'), Moment::parse('20261209T090000'), Ics::at('2026-12-14 09:00')],
            exclusions: [Moment::parse('20261221'), Moment::parse('20261228T140000Z'), Moment::parse('20261209T090000')],
        );

        self::assertSame(['2026-12-07 09:00 ', '2026-12-10 09:00 ', '2026-12-14 09:00 '], self::starts((new Expander())->expand($event, Ics::window('2026-12-01', '2027-02-01')), 'Y-m-d H:i'));
    }

    #[Test]
    public function untilBoundsTheInstantTheDateOrTheWallClock(): void
    {
        $window = Ics::window('2026-12-01', '2027-02-01');
        $count = static fn(string $until): int => count((new Expander())->expand(new Event(uid: 'a', start: Ics::at('2026-12-07 09:00'), rule: RecurrenceRule::parse('FREQ=DAILY;UNTIL=' . $until)), $window));

        self::assertSame(3, $count('20261209T140000Z'), 'UTC: the instance on the bound is the last');
        self::assertSame(2, $count('20261209T135959Z'));
        self::assertSame(3, $count('20261209'), 'a date: every instance of that local date');
        self::assertSame(3, $count('20261209T090000'), 'a floating time: the wall clock');
        self::assertSame(2, $count('20261209T085959'));
        $days = static fn(string $until): int => count((new Expander())->expand(new Event(uid: 'b', start: Moment::parse('20261207'), rule: RecurrenceRule::parse('FREQ=DAILY;UNTIL=' . $until)), $window));
        self::assertSame(3, $days('20261209'));
        self::assertSame(3, $days('20261209T235959Z'), 'a time bounds the dates of an all-day event');
        self::assertSame(1, $days('20261201'), 'DTSTART stays even past UNTIL');
        $tokyo = new Event(uid: 'c', start: Moment::parse('20261207'), rule: RecurrenceRule::parse('FREQ=DAILY;UNTIL=20261209T235959Z'));
        self::assertCount(3, (new Expander())->expand($tokyo, $window, TimeZone::named('Asia/Tokyo')), 'the dates themselves, wherever they are read');
    }

    #[Test]
    public function theWindowTakesInstancesThatShareTimeWithIt(): void
    {
        $long = new Event(uid: 'long', start: Moment::parse('20261221T220000Z'), duration: Duration::parse('PT4H'), rule: RecurrenceRule::parse('FREQ=DAILY'));
        $instant = new Event(uid: 'instant', start: Moment::parse('20261222T000000Z'));

        self::assertSame(['2026-12-21T22:00:00+00:00 ', '2026-12-22T22:00:00+00:00 '], self::starts((new Expander())->expand($long, Ics::window('2026-12-22', '2026-12-23')), DATE_ATOM), 'from the night before');
        self::assertCount(1, (new Expander())->expand($instant, Ics::window('2026-12-22', '2026-12-23')), 'an instant at the start is inside');
        self::assertCount(0, (new Expander())->expand($instant, Ics::window('2026-12-21', '2026-12-22')), 'an instant at the end is outside');
        self::assertCount(1, (new Expander())->expand($instant, Period::between(1797897600, 1797897600)), 'an empty window takes the instant it falls on');
        self::assertCount(1, (new Expander())->expand($long, Period::between(1797901200, 1797901200)), 'and the instance it falls inside');
        self::assertCount(0, (new Expander())->expand($long, Period::between(1797904800, 1797904800)), 'the end is outside');
        self::assertCount(0, (new Expander())->expand($instant, Period::between(1797897601, 1797897601)));
    }

    #[Test]
    public function aLongInstanceThatStartedBeforeTheWindowIsInIt(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20261201T090000Z'), end: Moment::parse('20261204T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY'));

        self::assertSame(['2026-12-18 ', '2026-12-19 ', '2026-12-20 ', '2026-12-21 '], self::starts((new Expander())->expand($event, Ics::window('2026-12-21', '2026-12-22')), 'Y-m-d'), 'three days long: from the 18th on');
    }

    #[Test]
    public function theWalkStartsEarlyEnoughForInstancesThatCrossAChangeOfOffset(): void
    {
        $event = new Event(uid: 'a', start: Ics::at('2026-03-08 00:00'), end: Ics::at('2026-03-08 03:00'), rule: RecurrenceRule::parse('FREQ=MINUTELY;INTERVAL=15'));

        self::assertSame(
            ['00:45', '01:00', '01:15', '01:30', '01:45', '03:00', '03:15', '03:30', '03:45'],
            array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format('H:i'), (new Expander())->expand($event, Ics::window('2026-03-08 07:30', '2026-03-08 08:00'))),
            'two hours each: from 00:45 EST, an hour more on the wall clock than in time',
        );
    }

    #[Test]
    public function anRdateInAnOverlapKeepsItsOwnInstantAndLength(): void
    {
        $event = new Event(uid: 'a', start: Ics::at('2026-10-31 01:30'), end: Ics::at('2026-10-31 02:30'), additions: [Moment::parse('20261101T063000Z')]);
        $occurrences = (new Expander())->expand($event, Ics::window('2026-11-01 05:00', '2026-11-01 08:00'));

        self::assertCount(1, $occurrences);
        self::assertSame(['2026-11-01T06:30:00+00:00', 3600], [$occurrences[0]->start->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM), $occurrences[0]->period()->seconds()], 'the second 01:30 of New York, for an hour');
    }

    #[Test]
    public function aTimedExdateTakesOutItsInstanceAloneAndADateTheWholeDay(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;BYHOUR=9,17;COUNT=6'), exclusions: [Moment::parse('20261221T090000Z'), Moment::parse('20261223')]);

        self::assertSame(['21 17:00 ', '22 09:00 ', '22 17:00 '], self::starts((new Expander())->expand($event, Ics::window('2026-12-21', '2026-12-25')), 'd H:i'));
    }

    #[Test]
    public function rdatesComeInOrderOfTheirInstantsWhateverTheirOrderOrZone(): void
    {
        $unsorted = new Event(uid: 'a', start: Moment::parse('20261201T090000Z'), additions: [Moment::parse('20270301T090000Z'), Moment::parse('20261221T090000Z')]);
        $york = new Event(uid: 'b', start: Ics::at('2026-12-21 09:00'), additions: [Moment::parse('20261221T130000Z')]);
        $tokyo = new Event(uid: 'c', start: Ics::at('2026-12-22 09:00', 'Asia/Tokyo'), additions: [Moment::parse('20261221T233000Z')]);

        self::assertCount(1, (new Expander())->expand($unsorted, Ics::window('2026-12-21', '2026-12-22')), 'an RDATE past the window given first');
        self::assertCount(1, (new Expander())->expand($york, Ics::window('2026-12-21 12:00', '2026-12-21 13:30')), '08:00 in New York comes before DTSTART at 09:00');
        self::assertCount(1, (new Expander())->expand($tokyo, Ics::window('2026-12-21 23:00', '2026-12-21 23:45')), '08:30 in Tokyo comes before DTSTART at 09:00');

        foreach (['America/New_York', 'Asia/Tokyo'] as $zone) {
            $pair = new Event(uid: 'd', start: Ics::at('2026-12-01 09:00', $zone), additions: [Moment::parse('20261221T140000Z'), Moment::parse('20261221T130000Z')]);
            self::assertCount(1, (new Expander())->expand($pair, Ics::window('2026-12-21 12:30', '2026-12-21 13:30')), 'two RDATEs an hour apart, the later first, on ' . $zone);
        }
    }

    #[Test]
    public function anRdateOnAnInstanceOfTheRuleIsThatInstance(): void
    {
        $event = new Event(uid: 'a', start: Ics::at('2026-12-21 09:00'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=2'), additions: [Moment::parse('20261222T140000Z')]);
        $occurrences = (new Expander())->expand($event, Ics::window('2026-12-21', '2026-12-24'));

        self::assertCount(2, $occurrences);
        self::assertSame('20261222T090000', $occurrences[1]->recurrenceId?->format(), 'the recurrence id the rule gives');
    }

    #[Test]
    public function theWindowLeavesOutWhatEndsWhereItStartsAndStartsWhereItEnds(): void
    {
        $daily = new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=5'));
        $long = new Event(uid: 'long', start: Moment::parse('20261221T220000Z'), duration: Duration::parse('PT4H'), rule: RecurrenceRule::parse('FREQ=DAILY'));
        $master = new Event(uid: 'm', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=3'));
        $window = Ics::window('2026-12-21', '2026-12-23 12:00');
        $override = static fn(?Duration $duration): Calendar => new Calendar(events: [$master, new Event(uid: 'm', start: Moment::parse('20261223T120000Z'), duration: $duration, recurrenceId: Moment::parse('20261222T090000Z'))]);

        self::assertSame(['23 09:00 '], self::starts((new Expander())->expand($daily, Ics::window('2026-12-23', '2026-12-24')), 'd H:i'), 'COUNT walks from DTSTART; what comes before the window stays out');
        self::assertCount(0, (new Expander())->expand($long, Ics::window('2026-12-22 02:00', '2026-12-22 03:00')), 'an instance that ends where the window starts');
        self::assertCount(1, (new Expander())->expand($long, Period::between(1797976800, 1797976800)), 'a window of no length at the start of an instance');
        self::assertSame(['21 09:00 ', '23 09:00 '], self::starts((new Expander())->occurrences($override(null), $window), 'd H:i'), 'an override of no length at the end of the window');
        self::assertSame(['21 09:00 ', '23 09:00 '], self::starts((new Expander())->occurrences($override(Duration::parse('PT1H')), $window), 'd H:i'), 'an override that starts at the end of the window');
    }

    #[Test]
    #[Group('fail-closed')]
    public function overridesCountTowardsTheLimitOfOccurrences(): void
    {
        $calendar = new Calendar(events: [
            new Event(uid: 'm', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=2')),
            new Event(uid: 'm', start: Moment::parse('20261222T150000Z'), recurrenceId: Moment::parse('20261222T090000Z')),
        ]);

        self::assertCount(2, (new Expander(new CalendarLimits(maxOccurrences: 2)))->occurrences($calendar, Ics::window('2026-12-21', '2026-12-23')));
        $this->expectException(ExpansionLimitException::class);
        (new Expander(new CalendarLimits(maxOccurrences: 1)))->occurrences($calendar, Ics::window('2026-12-21', '2026-12-23'));
    }

    #[Test]
    public function aWalkStopsAtTheEndOfTheWindow(): void
    {
        $minutes = new Event(uid: 'a', start: Moment::parse('20261221T000000Z'), rule: RecurrenceRule::parse('FREQ=MINUTELY'));

        self::assertCount(60, (new Expander(new CalendarLimits(maxSteps: 1982)))->expand($minutes, Ics::window('2026-12-21 10:00', '2026-12-21 11:00')), '661 minutes from DTSTART, three steps each, less the last move');
    }

    #[Test]
    public function anOldRuleWithoutCountStartsNearTheWindow(): void
    {
        $quarterHours = new Event(uid: 'a', start: Moment::parse('20000101T000000Z'), rule: RecurrenceRule::parse('FREQ=MINUTELY;INTERVAL=15'));
        $limits = new CalendarLimits(maxSteps: 20_000);

        self::assertCount(96, (new Expander($limits))->expand($quarterHours, Ics::window('2026-12-21', '2026-12-22')));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anOldRuleWithACountIsRefusedPastTheLimitOfSteps(): void
    {
        $limits = new CalendarLimits(maxSteps: 20_000);

        $this->expectException(ExpansionLimitException::class);
        $this->expectExceptionMessage('[CAL_4921] The recurrence rule needed more than 20000 steps to reach the window; it is refused rather than followed.');
        (new Expander($limits))->expand(new Event(uid: 'b', start: Moment::parse('20000101T000000Z'), rule: RecurrenceRule::parse('FREQ=MINUTELY;INTERVAL=15;COUNT=1000000')), Ics::window('2026-12-21', '2026-12-22'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRuleIsRefusedBeforeTheTimesOfOnePeriodFillTheMemory(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20260101T000000Z'), rule: RecurrenceRule::parse(Ics::everySecondOfTheYear()));
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            (new Expander())->expand($event, Ics::window('2026-12-21', '2026-12-22'));
            self::fail('refused');
        } catch (ExpansionLimitException) {
            self::assertLessThan(64 * 1_048_576, memory_get_peak_usage() - $before);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anExpansionReturnsNoMoreThanTheLimitOfOccurrences(): void
    {
        $daily = new Event(uid: 'a', start: Moment::parse('20260101T090000Z'), rule: RecurrenceRule::parse('FREQ=DAILY'));
        $calendar = new Calendar(events: [$daily, new Event(uid: 'b', start: Moment::parse('20260101T100000Z'), rule: RecurrenceRule::parse('FREQ=DAILY'))]);

        self::assertCount(10, (new Expander(new CalendarLimits(maxOccurrences: 10)))->expand($daily, Ics::window('2026-01-01', '2026-01-11')));

        $this->expectException(ExpansionLimitException::class);
        $this->expectExceptionMessage('[CAL_4921] The expansion would return more than 15 occurrences; ask for a shorter window.');
        (new Expander(new CalendarLimits(maxOccurrences: 15)))->occurrences($calendar, Ics::window('2026-01-01', '2026-01-11'));
    }

    #[Test]
    public function occurrencesComeOutByStartThenEndThenUid(): void
    {
        $calendar = new Calendar(events: [
            new Event(uid: 'c', start: Moment::parse('20261221T090000Z'), duration: Duration::parse('PT2H')),
            new Event(uid: 'b', start: Moment::parse('20261221T090000Z'), duration: Duration::parse('PT1H')),
            new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), duration: Duration::parse('PT2H')),
            new Event(uid: 'z', start: Moment::parse('20261221T080000Z')),
        ]);
        $order = array_map(static fn(Occurrence $occurrence): string => $occurrence->event->uid, (new Expander())->occurrences($calendar, Ics::window('2026-12-21', '2026-12-22')));

        self::assertSame(['z', 'b', 'a', 'c'], $order);
    }

    #[Test]
    public function aRuleNoDayCanSatisfyEndsAtTheWindow(): void
    {
        $never = new Event(uid: 'a', start: Moment::parse('20260101T090000Z'), rule: RecurrenceRule::parse('FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30'));

        self::assertCount(1, (new Expander(new CalendarLimits(maxSteps: 50_000)))->expand($never, Ics::window('2026-01-01', '2126-01-01')), 'DTSTART alone');
    }

    #[Test]
    public function aRuleWithAnIntervalNoHourCanReachGivesDtstartAlone(): void
    {
        $event = new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), rule: RecurrenceRule::parse('FREQ=HOURLY;INTERVAL=2;BYHOUR=10,12'));

        self::assertSame(['2026-12-21T09:00:00+00:00 '], self::starts((new Expander())->expand($event, Ics::window('2026-12-21', '2026-12-23')), DATE_ATOM));
    }

    /**
     * @param list<Occurrence> $occurrences
     *
     * @return list<string>
     */
    private static function starts(array $occurrences, string $format): array
    {
        return array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format($format) . ' ' . $occurrence->event->summary, $occurrences);
    }
}
