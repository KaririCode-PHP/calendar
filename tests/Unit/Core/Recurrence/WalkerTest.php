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
        yield 'a month BYMONTH leaves out' => ['FREQ=MONTHLY;BYMONTH=3;BYDAY=2SU', '20260101T020000', '20280101T000000', ['20260308T020000', '20270314T020000']];
        yield 'the week of the year before' => ['FREQ=YEARLY;BYWEEKNO=53;BYDAY=FR', '20200101T090000', '20220201T000000', ['20210101T090000']];
        yield 'week 1 in December' => ['FREQ=YEARLY;BYWEEKNO=1;BYDAY=MO', '20240101T090000', '20260201T000000', ['20240101T090000', '20241230T090000', '20251229T090000']];
        yield 'week -1 with WKST=SU' => ['FREQ=YEARLY;BYWEEKNO=-1;BYDAY=SU;WKST=SU', '20240101T090000', '20260101T000000', ['20241222T090000', '20251228T090000']];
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
        $minute = $at('FREQ=MINUTELY;INTERVAL=7', '20261221T090003', '20261221T100000');
        self::assertSame([9, 56, 3], [$minute->hour, $minute->minute, $minute->second], '09:00:03 + 8 × 7 minutes');
        $second = $at('FREQ=SECONDLY;INTERVAL=7', '19691231T235959', '19700101T000010');
        self::assertSame([0, 0, 6], [$second->hour, $second->minute, $second->second], 'before 1970 too');
    }

    #[Test]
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
    }

    /**
     * @return list<string>
     */
    private static function walk(string $rule, string $start, string $until): array
    {
        $startWall = Moment::parse($start)->wall;
        $walker = new Walker(Plan::compile(RecurrenceRule::parse($rule), $startWall));
        $times = [];

        foreach ($walker->walls(Cursor::at($startWall), $startWall, Moment::parse($until)->wall, new Budget(steps: 10_000_000, occurrences: 1)) as $wall) {
            $times[] = Moment::local($wall, TimeZone::floating())->format();
        }

        return $times;
    }
}
