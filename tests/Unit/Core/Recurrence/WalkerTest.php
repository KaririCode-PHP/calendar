<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core\Recurrence;

use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Core\Recurrence\Civil;
use KaririCode\Calendar\Core\Recurrence\Cursor;
use KaririCode\Calendar\Core\Recurrence\DayMatcher;
use KaririCode\Calendar\Core\Recurrence\DirectDays;
use KaririCode\Calendar\Core\Recurrence\Plan;
use KaririCode\Calendar\Core\Recurrence\Stepper;
use KaririCode\Calendar\Core\Recurrence\Walker;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Walker::class)]
#[CoversClass(Plan::class)]
#[CoversClass(DayMatcher::class)]
#[CoversClass(DirectDays::class)]
#[CoversClass(Stepper::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(Civil::class)]
#[CoversClass(Budget::class)]
final class WalkerTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('walks')]
    public function aRuleWalksToTheTimesItGives(string $rule, string $start, string $until, array $expected): void
    {
        self::assertSame($expected, self::walk($rule, $start, $until));
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function walks(): iterable
    {
        yield 'MINUTELY that no hour of BYHOUR can reach' => ['FREQ=MINUTELY;INTERVAL=120;BYHOUR=1', '20261221T000000', '20261231T000000', []];
        yield 'SECONDLY that no minute of BYMINUTE can reach' => ['FREQ=SECONDLY;INTERVAL=3600;BYMINUTE=30', '20261221T000000', '20261231T000000', []];
        yield 'HOURLY whose interval reaches no hour of BYHOUR' => ['FREQ=HOURLY;INTERVAL=2;BYHOUR=1,3', '20261221T000000', '20261231T000000', []];
        yield 'the last days of the calendar' => ['FREQ=YEARLY', '99981231T000000', '99991231T235959', ['99981231T000000', '99991231T000000']];
        yield 'the last months of the calendar' => ['FREQ=MONTHLY;BYMONTHDAY=31', '99991031T000000', '99991231T235959', ['99991031T000000', '99991231T000000']];
        yield 'the last days of the calendar, daily' => ['FREQ=DAILY;INTERVAL=2', '99991228T000000', '99991231T235959', ['99991228T000000', '99991230T000000']];
        yield 'BYSETPOS beyond the list' => ['FREQ=MONTHLY;BYDAY=MO;BYSETPOS=5,-5', '20261201T090000', '20270331T000000', ['20270301T090000', '20270329T090000']];
        yield 'the 1st of every month, yearly' => ['FREQ=YEARLY;BYMONTHDAY=1', '20261201T090000', '20270401T000000', ['20261201T090000', '20270101T090000', '20270201T090000', '20270301T090000']];
        yield 'the last Sunday of the year' => ['FREQ=YEARLY;BYDAY=-1SU', '20261201T090000', '20290101T000000', ['20261227T090000', '20271226T090000', '20281231T090000']];
        yield 'the 53rd Monday of a year with 53' => ['FREQ=YEARLY;BYDAY=53MO,-53MO', '20240101T090000', '20300101T000000', ['20240101T090000', '20241230T090000', '20290101T090000', '20291231T090000']];
        yield 'a sixth Sunday, which no month has, beside the first' => ['FREQ=YEARLY;BYMONTH=3;BYDAY=6SU,1SU,-6SU', '20260101T020000', '20280101T000000', ['20260301T020000', '20270307T020000']];
        yield 'a sixth Monday alone' => ['FREQ=MONTHLY;BYDAY=6MO', '20261201T090000', '20270331T000000', []];
        yield 'a month BYMONTH leaves out' => ['FREQ=MONTHLY;BYMONTH=3;BYDAY=2SU', '20260101T020000', '20280101T000000', ['20260308T020000', '20270314T020000']];
        yield 'the week of the year before' => ['FREQ=YEARLY;BYWEEKNO=53;BYDAY=FR', '20200101T090000', '20220201T000000', ['20210101T090000']];
        yield 'week 1 in December' => ['FREQ=YEARLY;BYWEEKNO=1;BYDAY=MO', '20240101T090000', '20260201T000000', ['20240101T090000', '20241230T090000', '20251229T090000']];
        yield 'week -1 with WKST=SU' => ['FREQ=YEARLY;BYWEEKNO=-1;BYDAY=SU;WKST=SU', '20240101T090000', '20260101T000000', ['20241222T090000', '20251228T090000']];
        yield 'HOURLY by weekday, across midnight' => ['FREQ=HOURLY;BYDAY=TU', '20261221T100000', '20261222T060000', ['20261222T000000', '20261222T010000', '20261222T020000', '20261222T030000', '20261222T040000', '20261222T050000', '20261222T060000']];
        yield 'HOURLY every five hours by weekday' => ['FREQ=HOURLY;INTERVAL=5;BYDAY=TU', '20261221T220000', '20261223T000000', ['20261222T030000', '20261222T080000', '20261222T130000', '20261222T180000', '20261222T230000']];
        yield 'HOURLY every three hours to one hour of BYHOUR' => ['FREQ=HOURLY;INTERVAL=3;BYHOUR=4', '20261221T010000', '20261223T000000', ['20261221T040000', '20261222T040000']];
        yield 'MINUTELY by weekday, across midnight' => ['FREQ=MINUTELY;BYDAY=TU', '20261221T235800', '20261222T000300', ['20261222T000000', '20261222T000100', '20261222T000200', '20261222T000300']];
        yield 'MINUTELY every seven minutes by weekday' => ['FREQ=MINUTELY;INTERVAL=7;BYDAY=WE', '20261222T230030', '20261223T003000', ['20261223T000330', '20261223T001030', '20261223T001730', '20261223T002430']];
        yield 'MINUTELY by hour, across midnight' => ['FREQ=MINUTELY;BYHOUR=0', '20261221T235800', '20261222T000300', ['20261222T000000', '20261222T000100', '20261222T000200', '20261222T000300']];
        yield 'SECONDLY by weekday, across midnight' => ['FREQ=SECONDLY;BYDAY=TU', '20261221T235958', '20261222T000003', ['20261222T000000', '20261222T000001', '20261222T000002', '20261222T000003']];
        yield 'SECONDLY every 13 seconds by weekday' => ['FREQ=SECONDLY;INTERVAL=13;BYDAY=TH', '20261223T235900', '20261224T000100', ['20261224T000005', '20261224T000018', '20261224T000031', '20261224T000044', '20261224T000057']];
        yield 'SECONDLY by hour and minute, across midnight' => ['FREQ=SECONDLY;BYHOUR=0;BYMINUTE=0', '20261221T235958', '20261222T000003', ['20261222T000000', '20261222T000001', '20261222T000002', '20261222T000003']];
        yield 'SECONDLY every seven seconds by minute' => ['FREQ=SECONDLY;INTERVAL=7;BYMINUTE=1', '20261221T235958', '20261222T000105', ['20261222T000101']];
        yield 'a window that ends on the first morning of a year' => ['FREQ=YEARLY;BYMONTH=1;BYDAY=FR', '20260102T090000', '20270101T120000', ['20260102T090000', '20260109T090000', '20260116T090000', '20260123T090000', '20260130T090000', '20270101T090000']];
        yield 'a window that ends on the first morning of a month' => ['FREQ=MONTHLY;BYMONTHDAY=1', '20261101T090000', '20261201T120000', ['20261101T090000', '20261201T090000']];
        yield 'a window that ends at the midnight of an instance' => ['FREQ=DAILY', '20261221T000000', '20261222T000000', ['20261221T000000', '20261222T000000']];
        yield 'BYMONTH out of order' => ['FREQ=YEARLY;BYMONTH=12,1;BYDAY=FR', '20260101T090000', '20261231T235959', ['20260102T090000', '20260109T090000', '20260116T090000', '20260123T090000', '20260130T090000', '20261204T090000', '20261211T090000', '20261218T090000', '20261225T090000']];
        yield 'BYHOUR out of order and repeated' => ['FREQ=DAILY;BYHOUR=17,9,9', '20261221T090000', '20261222T235959', ['20261221T090000', '20261221T170000', '20261222T090000', '20261222T170000']];
        yield 'the first Friday and last Saturday of a year, among its first and last days' => ['FREQ=YEARLY;BYDAY=1FR,-1SA;BYYEARDAY=1,2,3,4,5,6,7,-1,-2,-3,-4,-5,-6,-7', '20260101T090000', '20280101T000000', ['20260102T090000', '20261226T090000', '20270101T090000', '20271225T090000']];
        yield 'the last Friday and the Monday before the last of a month, among its later days' => ['FREQ=MONTHLY;BYDAY=-1FR,-2MO;BYMONTHDAY=15,16,17,18,19,20,21,22,23,24,25,26,27,28,29,30,31', '20261201T090000', '20270301T000000', ['20261221T090000', '20261225T090000', '20270118T090000', '20270129T090000', '20270215T090000', '20270226T090000']];
        yield 'week 1 on the 1st of a month' => ['FREQ=YEARLY;BYWEEKNO=1;BYMONTHDAY=1', '20260101T090000', '20290102T000000', ['20260101T090000', '20290101T090000']];
        yield 'MINUTELY back to its own minute after a whole day' => ['FREQ=MINUTELY;INTERVAL=60;BYHOUR=0', '20261221T003000', '20261223T010000', ['20261221T003000', '20261222T003000', '20261223T003000']];
        yield 'SECONDLY back to its own second after a whole day' => ['FREQ=SECONDLY;INTERVAL=3600;BYHOUR=0', '20261221T000030', '20261223T010000', ['20261221T000030', '20261222T000030', '20261223T000030']];
        yield 'MINUTELY that reaches BYHOUR every other day' => ['FREQ=MINUTELY;INTERVAL=100;BYHOUR=0', '20261221T000000', '20261225T010000', ['20261221T000000', '20261223T002000', '20261225T004000']];
        yield 'SECONDLY that reaches BYHOUR on the third day' => ['FREQ=SECONDLY;INTERVAL=7000;BYHOUR=0', '20261221T000000', '20261225T010000', ['20261221T000000', '20261223T003640']];
        yield 'the last day of the calendar, daily' => ['FREQ=DAILY', '99991229T000000', '99991231T235959', ['99991229T000000', '99991230T000000', '99991231T000000']];
        yield 'HOURLY every five hours to an hour five does not divide' => ['FREQ=HOURLY;INTERVAL=5;BYHOUR=1', '20261221T020000', '20261226T000000', ['20261225T010000']];
        yield 'HOURLY every 46 hours, on even hours' => ['FREQ=HOURLY;INTERVAL=46;BYHOUR=2', '20261221T000000', '20270201T000000', ['20270111T020000']];
        yield 'HOURLY every 50 hours, on even hours' => ['FREQ=HOURLY;INTERVAL=50;BYHOUR=2', '20261221T000000', '20270201T000000', ['20261223T020000', '20270117T020000']];
        yield 'MINUTELY every 118 minutes, on even minutes' => ['FREQ=MINUTELY;INTERVAL=118;BYMINUTE=2', '20261221T000000', '20261224T000000', ['20261223T090200']];
        yield 'MINUTELY every 122 minutes, on even minutes' => ['FREQ=MINUTELY;INTERVAL=122;BYMINUTE=2', '20261221T000000', '20261222T120000', ['20261221T020200']];
        yield 'SECONDLY every 118 seconds, on even seconds' => ['FREQ=SECONDLY;INTERVAL=118;BYSECOND=2', '20261221T000000', '20261221T010000', ['20261221T005702']];
        yield 'SECONDLY every 122 seconds, on even seconds' => ['FREQ=SECONDLY;INTERVAL=122;BYSECOND=2', '20261221T000000', '20261221T020000', ['20261221T000202', '20261221T010302']];
        yield 'the last day of a leap year' => ['FREQ=YEARLY;BYYEARDAY=-1', '20240101T090000', '20261231T235959', ['20241231T090000', '20251231T090000', '20261231T090000']];
        yield 'the Saturdays of a January that ends on one' => ['FREQ=YEARLY;BYMONTH=1;BYDAY=SA', '20260101T090000', '20260201T000000', ['20260103T090000', '20260110T090000', '20260117T090000', '20260124T090000', '20260131T090000']];
        yield 'BYSETPOS that picks one time twice' => ['FREQ=MONTHLY;BYMONTHDAY=15;BYSETPOS=1,-1', '20261201T090000', '20270301T000000', ['20261215T090000', '20270115T090000', '20270215T090000']];
        yield 'the first and the last of every weekday, among the first and last eight days of a year' => [
            'FREQ=YEARLY;BYYEARDAY=1,2,3,4,5,6,7,8,-8,-7,-6,-5,-4,-3,-2,-1;BYDAY=1MO,1TU,1WE,1TH,1FR,1SA,1SU,-1MO,-1TU,-1WE,-1TH,-1FR,-1SA,-1SU',
            '20240101T090000',
            '20251231T235959',
            [
                '20240101T090000', '20240102T090000', '20240103T090000', '20240104T090000', '20240105T090000', '20240106T090000', '20240107T090000',
                '20241225T090000', '20241226T090000', '20241227T090000', '20241228T090000', '20241229T090000', '20241230T090000', '20241231T090000',
                '20250101T090000', '20250102T090000', '20250103T090000', '20250104T090000', '20250105T090000', '20250106T090000', '20250107T090000',
                '20251225T090000', '20251226T090000', '20251227T090000', '20251228T090000', '20251229T090000', '20251230T090000', '20251231T090000',
            ],
        ];
        yield 'the first and the last of every weekday of a year' => [
            'FREQ=YEARLY;BYDAY=1MO,1TU,1WE,1TH,1FR,1SA,1SU,-1MO,-1TU,-1WE,-1TH,-1FR,-1SA,-1SU',
            '20240101T090000',
            '20251231T235959',
            [
                '20240101T090000', '20240102T090000', '20240103T090000', '20240104T090000', '20240105T090000', '20240106T090000', '20240107T090000',
                '20241225T090000', '20241226T090000', '20241227T090000', '20241228T090000', '20241229T090000', '20241230T090000', '20241231T090000',
                '20250101T090000', '20250102T090000', '20250103T090000', '20250104T090000', '20250105T090000', '20250106T090000', '20250107T090000',
                '20251225T090000', '20251226T090000', '20251227T090000', '20251228T090000', '20251229T090000', '20251230T090000', '20251231T090000',
            ],
        ];
    }

    #[Test]
    public function aWalkStartedNearATargetIsOnTheLatticeOfDtstart(): void
    {
        $at = static fn(string $rule, string $start, string $target): Cursor => (new Walker(Plan::compile(RecurrenceRule::parse($rule), Moment::parse($start)->wall)))->near(Moment::parse($start)->wall, Moment::parse($target)->wall);

        self::assertSame([2025, 1], [$at('FREQ=YEARLY;INTERVAL=3', '20190101T000000', '20271231T000000')->year, $at('FREQ=MONTHLY', '20190131T000000', '20190101T000000')->month], 'every third year from 2019; a target before DTSTART keeps DTSTART');
        self::assertSame([2026, 11], [$at('FREQ=MONTHLY;INTERVAL=5', '20260101T000000', '20270301T000000')->year, $at('FREQ=MONTHLY;INTERVAL=5', '20260101T000000', '20270301T000000')->month]);
        $week = $at('FREQ=WEEKLY;INTERVAL=2;WKST=SU', '20261223T090000', '20270120T000000');
        self::assertSame('20270117', Moment::onDay($week->day)->format(), 'a Sunday, two-weekly from the week of DTSTART');
        self::assertSame('20261223', Moment::onDay($at('FREQ=WEEKLY;INTERVAL=2', '20261223T090000', '20270101T000000')->day)->format(), 'inside the first period');
        self::assertSame('20261231', Moment::onDay($at('FREQ=DAILY;INTERVAL=10', '20261201T090000', '20270101T000000')->day)->format());
        $hour = $at('FREQ=HOURLY;INTERVAL=5', '20261221T090000', '20261222T035959');
        self::assertSame([Civil::days(2026, 12, 22), 0, 0], [$hour->day, $hour->hour, $hour->minute], '09:00 + 3 × 5 hours');
        $onTarget = $at('FREQ=HOURLY;INTERVAL=5', '20261221T090000', '20261222T000000');
        self::assertSame([Civil::days(2026, 12, 22), 0], [$onTarget->day, $onTarget->hour], 'a target on the lattice is its own period');
        $minute = $at('FREQ=MINUTELY;INTERVAL=7', '20261221T090003', '20261221T100000');
        self::assertSame([9, 56, 3], [$minute->hour, $minute->minute, $minute->second], '09:00:03 + 8 × 7 minutes');
        $second = $at('FREQ=SECONDLY;INTERVAL=7', '19691231T235959', '19700101T000010');
        self::assertSame([0, 0, 6], [$second->hour, $second->minute, $second->second], 'before 1970 too');
        $early = $at('FREQ=HOURLY;INTERVAL=5', '19691231T203000', '19700101T110000');
        self::assertSame([Civil::days(1970, 1, 1), 6, 30], [$early->day, $early->hour, $early->minute], '20:30 + 2 × 5 hours: 11:30 would start after the target');
        self::assertSame([2027, 3], [$at('FREQ=MONTHLY;INTERVAL=2', '20260101T000000', '20270301T000000')->year, $at('FREQ=MONTHLY;INTERVAL=2', '20260101T000000', '20270301T000000')->month], 'a target on the lattice');
    }

    /**
     * The cost model of the budget: each period pays for the days it looks
     * at, the times it gives and the positions BYSETPOS picks from them, and
     * each move to the next period pays one step, or one step per interval
     * for HOURLY, MINUTELY and SECONDLY, including the moves of a search
     * that finds no time.
     */
    #[Test]
    #[DataProvider('costs')]
    public function aWalkSpendsExactlyItsSteps(string $rule, string $start, string $until, int $cost): void
    {
        self::walk($rule, $start, $until, max(1, $cost));

        if ($cost === 0) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->expectException(ExpansionLimitException::class);
        self::walk($rule, $start, $until, $cost - 1);
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function costs(): iterable
    {
        yield 'DAILY, no day: 10 days looked at, 10 moves' => ['FREQ=DAILY;BYMONTH=2;BYMONTHDAY=30', '20260101T000000', '20260110T000000', 20];
        yield 'DAILY: 3 days and 3 times, 3 moves' => ['FREQ=DAILY', '20260101T090000', '20260103T235959', 9];
        yield 'YEARLY with days computed, none: 3 moves' => ['FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30', '20260101T000000', '20281231T235959', 3];
        yield 'MONTHLY with days computed, none: 3 moves' => ['FREQ=MONTHLY;BYMONTH=2;BYMONTHDAY=31', '20260101T000000', '20260331T235959', 3];
        yield 'WEEKLY, no day: 4 + 7 + 7 + 7 days, 4 moves' => ['FREQ=WEEKLY;BYMONTH=2', '20260101T000000', '20260121T000000', 29];
        yield 'MINUTELY: 198 moves to the next hour of BYHOUR' => ['FREQ=MINUTELY;INTERVAL=7;BYHOUR=1', '20261221T020000', '20261222T011000', 204];
        yield 'SECONDLY: 11829 moves to the next hour of BYHOUR' => ['FREQ=SECONDLY;INTERVAL=7;BYHOUR=1', '20261221T020000', '20261222T010010', 11838];
        yield 'HOURLY: 19 moves to the hour of BYHOUR' => ['FREQ=HOURLY;INTERVAL=5;BYHOUR=1', '20261221T020000', '20261222T030000', 20];
        yield 'HOURLY: a day BYDAY leaves out is crossed in one move' => ['FREQ=HOURLY;BYDAY=TU', '20261221T100000', '20261222T020000', 13];
        yield 'HOURLY: a whole day of moves back to its hour' => ['FREQ=HOURLY;BYHOUR=5', '20261221T050000', '20261222T060000', 52];
        yield 'MINUTELY: a search that finds no hour still pays its 12 moves' => ['FREQ=MINUTELY;INTERVAL=120;BYHOUR=1', '20261221T000000', '20261231T000000', 13];
        yield 'SECONDLY: a search that finds no minute still pays its 720 moves' => ['FREQ=SECONDLY;INTERVAL=120;BYMINUTE=1', '20261221T000000', '20261231T000000', 721];
        yield 'MONTHLY with BYSETPOS: 31 days, 8 times and 2 positions, 1 move' => ['FREQ=MONTHLY;BYDAY=MO;BYHOUR=9,17;BYSETPOS=1,-1', '20261201T000000', '20261231T235959', 42];
        yield 'a position BYSETPOS repeats is paid once: 2 days, 4 times, 2 positions, 2 moves' => ['FREQ=DAILY;BYHOUR=9,17;BYSETPOS=2,2,2,2', '20260101T000000', '20260102T235959', 10];
        yield 'an hour the interval never reaches costs nothing' => ['FREQ=HOURLY;INTERVAL=2;BYHOUR=1,3', '20261221T000000', '20261231T000000', 0];
    }

    #[Test]
    #[Group('fail-closed')]
    public function theBudgetCountsTheStepsOfTheWalk(): void
    {
        $walker = new Walker(Plan::compile(RecurrenceRule::parse('FREQ=DAILY;BYMONTH=2;BYMONTHDAY=30'), Moment::parse('20260101T000000')->wall));

        $this->expectException(ExpansionLimitException::class);
        $this->expectExceptionMessage('more than 1000 steps');

        foreach ($walker->walls(Cursor::at(Moment::parse('20260101T000000')->wall), Moment::parse('20260101T000000')->wall, Moment::parse('21000101T000000')->wall, new Budget(steps: 1000, occurrences: 1)) as $wall) {
            self::fail('no day can satisfy the rule: ' . $wall);
        }
    }

    #[Test]
    public function civilDaysCountFromTheEpochBothWays(): void
    {
        self::assertSame(0, Civil::days(1970, 1, 1));
        self::assertSame(-719162, Civil::days(1, 1, 1));
        self::assertSame(Stepper::LAST_DAY, Civil::days(9999, 12, 31));
        self::assertSame([1, 1, 1], Civil::date(-719162));
        self::assertSame([2000, 2, 29], Civil::date(Civil::days(2000, 2, 29)));
        self::assertSame(3, Civil::weekday(0), 'a Thursday');
        self::assertSame(2, Civil::weekday(-1), 'a Wednesday');
        self::assertSame(6, Civil::weekday(-4));
        self::assertSame([true, false, true, false], [Civil::isLeap(2000), Civil::isLeap(1900), Civil::isLeap(2024), Civil::isLeap(2026)]);
        self::assertSame([29, 28, 31, 30], [Civil::monthLength(2024, 2), Civil::monthLength(2026, 2), Civil::monthLength(2026, 12), Civil::monthLength(2026, 11)]);
        self::assertSame([-1, 86399], [Civil::dayOf(-1), Civil::secondOfDay(-1)]);
        self::assertSame([1969, 12, 31, 23, 59, 59], Civil::parts(-1));
        self::assertSame(-21, Plan::nth(-3, 0));
        self::assertSame([4, 1], [Plan::gcd(12, 8), Plan::gcd(7, 1440)]);
    }

    #[Test]
    public function civilDatesAgreeWithPhpOnEveryDayOfAFourHundredYearCycle(): void
    {
        $wrong = [];

        for ($day = Civil::days(2000, 3, 1), $end = $day + 146097; $day < $end; ++$day) {
            [$year, $month, $date] = Civil::date($day);

            if (gmdate('Y-n-j', $day * Civil::DAY) !== $year . '-' . $month . '-' . $date || Civil::days(year: $year, month: $month, day: $date) !== $day) {
                $wrong[] = $day;
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function civilDatesAgreeWithTheProlepticGregorianCalendarOfPhp(): void
    {
        for ($day = Civil::days(1, 1, 1); $day <= Stepper::LAST_DAY; $day += 97) {
            $timestamp = $day * Civil::DAY;
            [$year, $month, $date] = array_map(intval(...), explode('-', gmdate('Y-n-j', $timestamp)));

            self::assertSame([$year, $month, $date], Civil::date($day), (string) $day);
            self::assertSame($day, Civil::days(year: $year, month: $month, day: $date));
            self::assertSame((int) gmdate('N', $timestamp) - 1, Civil::weekday($day));
            self::assertSame([gmdate('L', $timestamp) === '1', (int) gmdate('t', $timestamp)], [Civil::isLeap($year), Civil::monthLength($year, $month)]);
        }
    }

    /**
     * @return list<string>
     */
    private static function walk(string $rule, string $start, string $until, int $steps = 10_000_000): array
    {
        $startWall = Moment::parse($start)->wall;
        $walker = new Walker(Plan::compile(RecurrenceRule::parse($rule), $startWall));
        $times = [];

        foreach ($walker->walls(Cursor::at($startWall), $startWall, Moment::parse($until)->wall, new Budget(steps: $steps, occurrences: 1)) as $wall) {
            $times[] = Moment::local($wall, TimeZone::floating())->format();
        }

        return $times;
    }
}
