<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Recurrence\Bound;
use KaririCode\Calendar\Core\Recurrence\Budget;
use KaririCode\Calendar\Core\Recurrence\Exclusions;
use KaririCode\Calendar\Core\Recurrence\Length;
use KaririCode\Calendar\Core\Recurrence\RecurrenceSet;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every example of RFC 5545 §3.8.5.3, on America/New_York as the RFC
 * writes them, expanded by the Expander: the local times it lists, with
 * the change of offset at the end of daylight time where the RFC marks it.
 * A "forever" rule is checked on its first instances.
 */
#[CoversClass(Expander::class)]
#[CoversClass(RecurrenceSet::class)]
#[CoversClass(Length::class)]
#[CoversClass(Bound::class)]
#[CoversClass(Exclusions::class)]
#[CoversClass(Budget::class)]
final class Rfc5545ExamplesTest extends TestCase
{
    /**
     * @param list<string> $expected local times, "Ymd\THi"; "none" last when no time follows
     */
    #[Test]
    #[DataProvider('examples')]
    public function theExampleGivesTheTimesTheRfcLists(string $start, string $rule, array $expected, string $exclusion = '', string $until = '2008-01-01'): void
    {
        $event = new Event(
            uid: 'rfc@example.com',
            start: Ics::at($start),
            rule: RecurrenceRule::parse($rule),
            exclusions: $exclusion === '' ? [] : [Ics::at($exclusion)],
        );
        $occurrences = (new Expander())->expand($event, Ics::window('1996-01-01', $until));
        $times = array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format('Ymd\THi'), $occurrences);

        $complete = end($expected) === 'none';
        $expected = $complete ? array_slice($expected, 0, -1) : $expected;

        self::assertSame($expected, $complete ? $times : array_slice($times, 0, count($expected)));

        foreach ($occurrences as $occurrence) {
            self::assertSame('America/New_York', $occurrence->start->getTimezone()->getName());
        }
    }

    #[Test]
    public function theOffsetChangesWithDaylightTimeWhileTheWallClockStays(): void
    {
        $event = new Event(uid: 'rfc@example.com', start: Ics::at('1997-09-02 09:00'), rule: RecurrenceRule::parse('FREQ=WEEKLY;COUNT=10'));
        $starts = array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format(DATE_ATOM), (new Expander())->expand($event, Ics::window('1997-01-01', '1998-01-01')));

        self::assertSame('1997-10-21T09:00:00-04:00', $starts[7], 'EDT');
        self::assertSame('1997-10-28T09:00:00-05:00', $starts[8], 'EST');
        self::assertCount(10, $starts);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: list<string>, 3?: string, 4?: string}>
     */
    public static function examples(): iterable
    {
        $nine = static fn(string ...$days): array => array_values(array_map(static fn(string $day): string => $day . 'T0900', $days));

        yield 'daily for 10 occurrences' => ['1997-09-02 09:00', 'FREQ=DAILY;COUNT=10', $nine(...self::days('1997-09-02', '1997-09-11'))];
        yield 'daily until December 24, 1997' => ['1997-09-02 09:00', 'FREQ=DAILY;UNTIL=19971224T000000Z', [...$nine(...self::days('1997-09-02', '1997-12-23')), 'none']];
        yield 'every other day' => ['1997-09-02 09:00', 'FREQ=DAILY;INTERVAL=2', $nine(...self::days('1997-09-02', '1997-12-31', 2))];
        yield 'every 10 days, 5 occurrences' => ['1997-09-02 09:00', 'FREQ=DAILY;INTERVAL=10;COUNT=5', [...$nine('19970902', '19970912', '19970922', '19971002', '19971012'), 'none']];
        yield 'every day in January, for 3 years (yearly)' => ['1998-01-01 09:00', 'FREQ=YEARLY;UNTIL=20000131T140000Z;BYMONTH=1;BYDAY=SU,MO,TU,WE,TH,FR,SA', [...$nine(...self::days('1998-01-01', '1998-01-31'), ...self::days('1999-01-01', '1999-01-31'), ...self::days('2000-01-01', '2000-01-31')), 'none']];
        yield 'every day in January, for 3 years (daily)' => ['1998-01-01 09:00', 'FREQ=DAILY;UNTIL=20000131T140000Z;BYMONTH=1', [...$nine(...self::days('1998-01-01', '1998-01-31'), ...self::days('1999-01-01', '1999-01-31'), ...self::days('2000-01-01', '2000-01-31')), 'none']];
        yield 'weekly for 10 occurrences' => ['1997-09-02 09:00', 'FREQ=WEEKLY;COUNT=10', [...$nine('19970902', '19970909', '19970916', '19970923', '19970930', '19971007', '19971014', '19971021', '19971028', '19971104'), 'none']];
        yield 'weekly until December 24, 1997' => ['1997-09-02 09:00', 'FREQ=WEEKLY;UNTIL=19971224T000000Z', [...$nine(...self::days('1997-09-02', '1997-12-23', 7)), 'none']];
        yield 'every other week' => ['1997-09-02 09:00', 'FREQ=WEEKLY;INTERVAL=2;WKST=SU', $nine('19970902', '19970916', '19970930', '19971014', '19971028', '19971111', '19971125', '19971209', '19971223', '19980106', '19980120', '19980203', '19980217')];
        yield 'Tuesday and Thursday for five weeks (until)' => ['1997-09-02 09:00', 'FREQ=WEEKLY;UNTIL=19971007T000000Z;WKST=SU;BYDAY=TU,TH', [...$nine('19970902', '19970904', '19970909', '19970911', '19970916', '19970918', '19970923', '19970925', '19970930', '19971002'), 'none']];
        yield 'Tuesday and Thursday for five weeks (count)' => ['1997-09-02 09:00', 'FREQ=WEEKLY;COUNT=10;WKST=SU;BYDAY=TU,TH', [...$nine('19970902', '19970904', '19970909', '19970911', '19970916', '19970918', '19970923', '19970925', '19970930', '19971002'), 'none']];
        yield 'every other week on Monday, Wednesday and Friday' => ['1997-09-01 09:00', 'FREQ=WEEKLY;INTERVAL=2;UNTIL=19971224T000000Z;WKST=SU;BYDAY=MO,WE,FR', [...$nine('19970901', '19970903', '19970905', '19970915', '19970917', '19970919', '19970929', '19971001', '19971003', '19971013', '19971015', '19971017', '19971027', '19971029', '19971031', '19971110', '19971112', '19971114', '19971124', '19971126', '19971128', '19971208', '19971210', '19971212', '19971222'), 'none']];
        yield 'every other week on Tuesday and Thursday, 8 occurrences' => ['1997-09-02 09:00', 'FREQ=WEEKLY;INTERVAL=2;COUNT=8;WKST=SU;BYDAY=TU,TH', [...$nine('19970902', '19970904', '19970916', '19970918', '19970930', '19971002', '19971014', '19971016'), 'none']];
        yield 'monthly on the first Friday, 10 occurrences' => ['1997-09-05 09:00', 'FREQ=MONTHLY;COUNT=10;BYDAY=1FR', [...$nine('19970905', '19971003', '19971107', '19971205', '19980102', '19980206', '19980306', '19980403', '19980501', '19980605'), 'none']];
        yield 'monthly on the first Friday until December 24, 1997' => ['1997-09-05 09:00', 'FREQ=MONTHLY;UNTIL=19971224T000000Z;BYDAY=1FR', [...$nine('19970905', '19971003', '19971107', '19971205'), 'none']];
        yield 'every other month on the first and last Sunday' => ['1997-09-07 09:00', 'FREQ=MONTHLY;INTERVAL=2;COUNT=10;BYDAY=1SU,-1SU', [...$nine('19970907', '19970928', '19971102', '19971130', '19980104', '19980125', '19980301', '19980329', '19980503', '19980531'), 'none']];
        yield 'the second-to-last Monday for 6 months' => ['1997-09-22 09:00', 'FREQ=MONTHLY;COUNT=6;BYDAY=-2MO', [...$nine('19970922', '19971020', '19971117', '19971222', '19980119', '19980216'), 'none']];
        yield 'the third-to-last day of the month' => ['1997-09-28 09:00', 'FREQ=MONTHLY;BYMONTHDAY=-3', $nine('19970928', '19971029', '19971128', '19971229', '19980129', '19980226')];
        yield 'the 2nd and 15th, 10 occurrences' => ['1997-09-02 09:00', 'FREQ=MONTHLY;COUNT=10;BYMONTHDAY=2,15', [...$nine('19970902', '19970915', '19971002', '19971015', '19971102', '19971115', '19971202', '19971215', '19980102', '19980115'), 'none']];
        yield 'the first and last day, 10 occurrences' => ['1997-09-30 09:00', 'FREQ=MONTHLY;COUNT=10;BYMONTHDAY=1,-1', [...$nine('19970930', '19971001', '19971031', '19971101', '19971130', '19971201', '19971231', '19980101', '19980131', '19980201'), 'none']];
        yield 'every 18 months on the 10th to the 15th' => ['1997-09-10 09:00', 'FREQ=MONTHLY;INTERVAL=18;COUNT=10;BYMONTHDAY=10,11,12,13,14,15', [...$nine('19970910', '19970911', '19970912', '19970913', '19970914', '19970915', '19990310', '19990311', '19990312', '19990313'), 'none']];
        yield 'every Tuesday, every other month' => ['1997-09-02 09:00', 'FREQ=MONTHLY;INTERVAL=2;BYDAY=TU', $nine('19970902', '19970909', '19970916', '19970923', '19970930', '19971104', '19971111', '19971118', '19971125', '19980106', '19980113', '19980120', '19980127', '19980303', '19980310', '19980317', '19980324', '19980331')];
        yield 'yearly in June and July, 10 occurrences' => ['1997-06-10 09:00', 'FREQ=YEARLY;COUNT=10;BYMONTH=6,7', [...$nine('19970610', '19970710', '19980610', '19980710', '19990610', '19990710', '20000610', '20000710', '20010610', '20010710'), 'none']];
        yield 'every other year on January, February and March' => ['1997-03-10 09:00', 'FREQ=YEARLY;INTERVAL=2;COUNT=10;BYMONTH=1,2,3', [...$nine('19970310', '19990110', '19990210', '19990310', '20010110', '20010210', '20010310', '20030110', '20030210', '20030310'), 'none']];
        yield 'every third year on the 1st, 100th and 200th day' => ['1997-01-01 09:00', 'FREQ=YEARLY;INTERVAL=3;COUNT=10;BYYEARDAY=1,100,200', [...$nine('19970101', '19970410', '19970719', '20000101', '20000409', '20000718', '20030101', '20030410', '20030719', '20060101'), 'none']];
        yield 'every 20th Monday of the year' => ['1997-05-19 09:00', 'FREQ=YEARLY;BYDAY=20MO', $nine('19970519', '19980518', '19990517')];
        yield 'Monday of week number 20' => ['1997-05-12 09:00', 'FREQ=YEARLY;BYWEEKNO=20;BYDAY=MO', $nine('19970512', '19980511', '19990517')];
        yield 'every Thursday in March' => ['1997-03-13 09:00', 'FREQ=YEARLY;BYMONTH=3;BYDAY=TH', $nine('19970313', '19970320', '19970327', '19980305', '19980312', '19980319', '19980326', '19990304', '19990311', '19990318', '19990325')];
        yield 'every Thursday of June, July and August' => ['1997-06-05 09:00', 'FREQ=YEARLY;BYDAY=TH;BYMONTH=6,7,8', $nine('19970605', '19970612', '19970619', '19970626', '19970703', '19970710', '19970717', '19970724', '19970731', '19970807', '19970814', '19970821', '19970828', '19980604', '19980611', '19980618', '19980625', '19980702', '19980709', '19980716', '19980723', '19980730', '19980806', '19980813', '19980820', '19980827', '19990603', '19990610', '19990617', '19990624', '19990701', '19990708', '19990715', '19990722', '19990729', '19990805', '19990812', '19990819', '19990826')];
        yield 'every Friday the 13th' => ['1997-09-02 09:00', 'FREQ=MONTHLY;BYDAY=FR;BYMONTHDAY=13', $nine('19980213', '19980313', '19981113', '19990813', '20001013'), '1997-09-02 09:00'];
        yield 'the first Saturday after the first Sunday' => ['1997-09-13 09:00', 'FREQ=MONTHLY;BYDAY=SA;BYMONTHDAY=7,8,9,10,11,12,13', $nine('19970913', '19971011', '19971108', '19971213', '19980110', '19980207', '19980307', '19980411', '19980509', '19980613')];
        yield 'the United States presidential election day' => ['1996-11-05 09:00', 'FREQ=YEARLY;INTERVAL=4;BYMONTH=11;BYDAY=TU;BYMONTHDAY=2,3,4,5,6,7,8', $nine('19961105', '20001107', '20041102')];
        yield 'the third Tuesday, Wednesday or Thursday, 3 months' => ['1997-09-04 09:00', 'FREQ=MONTHLY;COUNT=3;BYDAY=TU,WE,TH;BYSETPOS=3', [...$nine('19970904', '19971007', '19971106'), 'none']];
        yield 'the second-to-last weekday of the month' => ['1997-09-29 09:00', 'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-2', $nine('19970929', '19971030', '19971127', '19971230', '19980129', '19980226', '19980330')];
        // The RFC writes UNTIL=19970902T170000Z, which is 13:00 EDT and ends the list at 12:00;
        // 17:00 EDT, the end of the day the example describes, is 21:00Z.
        yield 'every 3 hours from 9:00 to 17:00' => ['1997-09-02 09:00', 'FREQ=HOURLY;INTERVAL=3;UNTIL=19970902T210000Z', ['19970902T0900', '19970902T1200', '19970902T1500', 'none']];
        yield 'every 15 minutes, 6 occurrences' => ['1997-09-02 09:00', 'FREQ=MINUTELY;INTERVAL=15;COUNT=6', ['19970902T0900', '19970902T0915', '19970902T0930', '19970902T0945', '19970902T1000', '19970902T1015', 'none']];
        yield 'every hour and a half, 4 occurrences' => ['1997-09-02 09:00', 'FREQ=MINUTELY;INTERVAL=90;COUNT=4', ['19970902T0900', '19970902T1030', '19970902T1200', '19970902T1330', 'none']];
        yield 'every 20 minutes from 9:00 to 16:40 (daily)' => ['1997-09-02 09:00', 'FREQ=DAILY;BYHOUR=9,10,11,12,13,14,15,16;BYMINUTE=0,20,40', [...self::twentyMinutes('19970902'), ...self::twentyMinutes('19970903'), 'none'], '', '1997-09-04 04:00'];
        yield 'every 20 minutes from 9:00 to 16:40 (minutely)' => ['1997-09-02 09:00', 'FREQ=MINUTELY;INTERVAL=20;BYHOUR=9,10,11,12,13,14,15,16', [...self::twentyMinutes('19970902'), ...self::twentyMinutes('19970903'), 'none'], '', '1997-09-04 04:00'];
        yield 'WKST=MO' => ['1997-08-05 09:00', 'FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=MO', [...$nine('19970805', '19970810', '19970819', '19970824'), 'none']];
        yield 'WKST=SU' => ['1997-08-05 09:00', 'FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=SU', [...$nine('19970805', '19970817', '19970819', '19970831'), 'none']];
        yield 'February 30 is ignored' => ['2007-01-15 09:00', 'FREQ=MONTHLY;BYMONTHDAY=15,30;COUNT=5', [...$nine('20070115', '20070130', '20070215', '20070315', '20070330'), 'none']];
    }

    /**
     * @return list<string> "Ymd" from one date to another, every $step days
     */
    private static function days(string $from, string $to, int $step = 1): array
    {
        $days = [];

        foreach (new DatePeriod(new DateTimeImmutable($from), new DateInterval('P' . $step . 'D'), (new DateTimeImmutable($to))->modify('+1 day')) as $day) {
            $days[] = $day->format('Ymd');
        }

        return $days;
    }

    /**
     * @return list<string>
     */
    private static function twentyMinutes(string $day): array
    {
        $times = [];

        foreach (range(9, 16) as $hour) {
            foreach ([0, 20, 40] as $minute) {
                $times[] = sprintf('%sT%02d%02d', $day, $hour, $minute);
            }
        }

        return $times;
    }
}
