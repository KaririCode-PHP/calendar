<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core;

use DateTimeImmutable;
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Availability;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidValueException;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Conflict;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Availability::class)]
final class AvailabilityTest extends TestCase
{
    #[Test]
    public function busyTimeMergesWhatOverlapsOrTouchesWithinTheWindow(): void
    {
        $occurrences = [
            self::at('10:00', '11:00'),
            self::at('08:00', '09:30'),
            self::at('09:00', '09:15'),
            self::at('11:00', '11:30'),
            self::at('13:00', '13:00'),
            self::at('16:00', '19:00'),
            self::at('12:00', '12:30', transparency: Transparency::Transparent),
            self::at('14:00', '15:00', status: EventStatus::Cancelled),
        ];

        self::assertSame(['09:00-09:30', '10:00-11:30', '16:00-17:00'], self::spans((new Availability())->busy($occurrences, self::day('09:00', '17:00'))));
        self::assertSame(['09:30-10:00', '11:30-16:00'], self::spans((new Availability())->free($occurrences, self::day('09:00', '17:00'))));
        self::assertSame(['08:00-09:30', '10:00-11:30', '16:00-19:00'], self::spans((new Availability())->busy(new \ArrayIterator($occurrences), self::day('00:00', '23:59'))), 'any iterable');
    }

    #[Test]
    public function busyTimeIsMergedInWhateverOrderItComesAndEndsWhereTheWindowStarts(): void
    {
        $window = self::day('08:00', '17:00');

        self::assertSame(['09:00-12:00'], self::spans((new Availability())->busy([self::at('09:00', '11:00'), self::at('10:00', '12:00')], $window)));
        self::assertSame(['09:00-12:00'], self::spans((new Availability())->busy([self::at('10:00', '12:00'), self::at('09:00', '11:00')], $window)));
        self::assertSame([], (new Availability())->busy([self::at('07:00', '08:00'), self::at('17:00', '18:00')], $window), 'what touches the window from outside');
        self::assertSame(['08:00-17:00'], self::spans((new Availability())->free([self::at('07:00', '08:00')], $window)));
    }

    #[Test]
    public function aWindowWithNothingBookedIsFreeAndOneFullyBookedHasNoFreeTime(): void
    {
        $window = self::day('09:00', '17:00');

        self::assertSame([], (new Availability())->busy([], $window));
        self::assertSame(['09:00-17:00'], self::spans((new Availability())->free([], $window)));
        self::assertSame([], (new Availability())->free([self::at('08:00', '18:00')], $window));
        self::assertSame(['09:00-12:00'], self::spans((new Availability())->free([self::at('12:00', '18:00')], $window)));
        self::assertSame(['12:00-17:00'], self::spans((new Availability())->free([self::at('08:00', '12:00')], $window)));
    }

    #[Test]
    public function slotsFollowTheGridOfTheWindowInsideTheFreeTime(): void
    {
        $occurrences = [self::at('10:10', '11:00'), self::at('12:00', '13:00')];
        $window = self::day('09:00', '14:00');

        self::assertSame(['09:00-09:30', '09:30-10:00', '11:00-11:30', '11:30-12:00', '13:00-13:30', '13:30-14:00'], self::spans((new Availability())->slots($occurrences, $window, lengthSeconds: 1800)));
        self::assertSame(['09:00-10:00', '11:00-12:00', '13:00-14:00'], self::spans((new Availability())->slots($occurrences, $window, lengthSeconds: 3600, stepSeconds: 900)));
        self::assertSame(['09:00-09:45', '09:15-10:00', '11:00-11:45', '11:15-12:00', '13:00-13:45', '13:15-14:00'], self::spans((new Availability())->slots($occurrences, $window, lengthSeconds: 2700, stepSeconds: 900)));
        self::assertSame(['09:00-09:40', '09:20-10:00', '11:00-11:40', '11:20-12:00'], self::spans((new Availability())->slots([self::at('10:10', '11:00')], self::day('09:00', '12:00'), lengthSeconds: 2400, stepSeconds: 1200)));
        self::assertSame(['11:20-11:50'], self::spans((new Availability())->slots([self::at('09:00', '11:10')], self::day('09:00', '12:00'), lengthSeconds: 1800, stepSeconds: 1200)), 'the grid starts at the window');
        $late = new Occurrence(event: new Event(uid: 'late', start: Moment::parse('20261221T090000Z')), start: new DateTimeImmutable('2026-12-21T09:00:00Z'), end: new DateTimeImmutable('2026-12-21T10:00:01Z'));
        self::assertSame(['10:30-11:00', '11:00-11:30', '11:30-12:00'], self::spans((new Availability())->slots([$late], self::day('09:00', '12:00'), lengthSeconds: 1800)), 'a second past a point of the grid waits for the next');
        $seconds = (new Availability())->slots([], new Period(new DateTimeImmutable('2026-12-21T09:00:00Z'), new DateTimeImmutable('2026-12-21T09:00:03Z')), lengthSeconds: 1);
        self::assertSame(['09:00:00', '09:00:01', '09:00:02'], array_map(static fn(Period $slot): string => $slot->start->format('H:i:s'), $seconds), 'slots of one second');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSlotLastsAtLeastASecondAndTheirNumberIsBounded(): void
    {
        try {
            (new Availability())->slots([], self::day('09:00', '10:00'), lengthSeconds: 0);
            self::fail('a slot of no length');
        } catch (InvalidValueException $error) {
            self::assertSame('[CAL_4960] The scheduling request is not valid: a slot and its step last at least one second.', $error->getMessage());
        }

        try {
            (new Availability())->slots([], self::day('09:00', '10:00'), lengthSeconds: 60, stepSeconds: -1);
            self::fail('a step backwards');
        } catch (InvalidValueException) {
        }

        self::assertCount(60, (new Availability(new CalendarLimits(maxOccurrences: 60)))->slots([], self::day('09:00', '10:00'), lengthSeconds: 60));
        $this->expectException(ExpansionLimitException::class);
        (new Availability(new CalendarLimits(maxOccurrences: 59)))->slots([], self::day('09:00', '10:00'), lengthSeconds: 60);
    }

    #[Test]
    public function conflictsPairTheBusyOccurrencesThatShareTime(): void
    {
        $review = self::at('09:00', '10:00', 'review');
        $standup = self::at('09:30', '09:45', 'standup');
        $lunch = self::at('09:40', '11:00', 'lunch');
        $after = self::at('11:00', '12:00', 'after');
        $free = self::at('09:00', '12:00', 'free', transparency: Transparency::Transparent);
        $conflicts = (new Availability())->conflicts([$lunch, $after, $standup, $review, $free]);

        self::assertSame(
            ['review × standup 09:30-09:45', 'review × lunch 09:40-10:00', 'standup × lunch 09:40-09:45'],
            array_map(static fn(Conflict $conflict): string => $conflict->first->event->summary . ' × ' . $conflict->second->event->summary . ' ' . self::spans([$conflict->overlap])[0], $conflicts),
        );
        self::assertSame([], (new Availability())->conflicts([$review, $after]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function conflictsPastTheLimitAreRefused(): void
    {
        $occurrences = [self::at('09:40', '11:00', 'lunch'), self::at('09:30', '09:45', 'standup'), self::at('09:00', '10:00', 'review')];

        $this->expectException(ExpansionLimitException::class);
        (new Availability(new CalendarLimits(maxOccurrences: 2)))->conflicts($occurrences);
    }

    #[Test]
    public function periodsAreOnTheClockOfTheWindowsStart(): void
    {
        $window = Ics::window('2026-12-21 09:00', '2026-12-21 17:00', 'America/Sao_Paulo');
        $busy = (new Availability())->busy([self::at('13:00', '14:00')], $window);

        self::assertSame('2026-12-21T10:00:00-03:00', $busy[0]->start->format(DATE_ATOM));
    }

    private static function at(string $start, string $end, string $summary = '', Transparency $transparency = Transparency::Opaque, ?EventStatus $status = null): Occurrence
    {
        return new Occurrence(
            event: new Event(uid: $summary . $start, start: Moment::parse('20261221T000000Z'), summary: $summary, status: $status, transparency: $transparency),
            start: new DateTimeImmutable('2026-12-21T' . $start . ':00Z'),
            end: new DateTimeImmutable('2026-12-21T' . $end . ':00Z'),
        );
    }

    private static function day(string $start, string $end): Period
    {
        return new Period(new DateTimeImmutable('2026-12-21T' . $start . ':00Z'), new DateTimeImmutable('2026-12-21T' . $end . ':00Z'));
    }

    /**
     * @param list<Period> $periods
     *
     * @return list<string>
     */
    private static function spans(array $periods): array
    {
        return array_map(static fn(Period $period): string => $period->start->format('H:i') . '-' . $period->end->format('H:i'), $periods);
    }
}
