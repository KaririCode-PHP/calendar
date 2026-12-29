<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\ValueObject;

use KaririCode\Calendar\Enum\Frequency;
use KaririCode\Calendar\Enum\Weekday;
use KaririCode\Calendar\Exception\InvalidRuleException;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;
use KaririCode\Calendar\ValueObject\WeekdayNum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecurrenceRule::class)]
#[CoversClass(WeekdayNum::class)]
#[CoversClass(Frequency::class)]
#[CoversClass(Weekday::class)]
final class RecurrenceRuleTest extends TestCase
{
    #[Test]
    #[DataProvider('rules')]
    public function aRuleIsReadInAnyOrderAndWrittenWithFreqFirst(string $text, string $canonical): void
    {
        $rule = RecurrenceRule::parse($text);

        self::assertSame($canonical, $rule->format());
        self::assertSame($canonical, RecurrenceRule::parse($canonical)->format());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rules(): iterable
    {
        yield 'the simplest' => ['FREQ=DAILY', 'FREQ=DAILY'];
        yield 'every part' => [
            'WKST=SU;BYSETPOS=1,-1;BYMONTH=1,12;BYYEARDAY=1,-366;BYMONTHDAY=1,-31;BYDAY=MO,-1FR,+2TU;BYHOUR=0,23;BYMINUTE=0,59;BYSECOND=0,59;INTERVAL=2;COUNT=3;FREQ=YEARLY',
            'FREQ=YEARLY;COUNT=3;INTERVAL=2;BYSECOND=0,59;BYMINUTE=0,59;BYHOUR=0,23;BYDAY=MO,-1FR,2TU;BYMONTHDAY=1,-31;BYYEARDAY=1,-366;BYMONTH=1,12;BYSETPOS=1,-1;WKST=SU',
        ];
        yield 'weeks of the year' => ['BYDAY=MO,SU;BYWEEKNO=1,-1,53;FREQ=YEARLY', 'FREQ=YEARLY;BYDAY=MO,SU;BYWEEKNO=1,-1,53'];
        yield 'lowercase and the property name' => ['rrule:freq=weekly;byday=mo,we', 'FREQ=WEEKLY;BYDAY=MO,WE'];
        yield 'spaces around' => ['  FREQ=MONTHLY;BYMONTHDAY=15 ', 'FREQ=MONTHLY;BYMONTHDAY=15'];
        yield 'the default WKST and INTERVAL left out' => ['FREQ=WEEKLY;INTERVAL=1;WKST=MO', 'FREQ=WEEKLY'];
        yield 'UNTIL in UTC' => ['FREQ=DAILY;UNTIL=19971224T000000Z', 'FREQ=DAILY;UNTIL=19971224T000000Z'];
        yield 'UNTIL floating' => ['FREQ=DAILY;UNTIL=19971224T000000', 'FREQ=DAILY;UNTIL=19971224T000000'];
        yield 'UNTIL a date' => ['FREQ=DAILY;UNTIL=19971224', 'FREQ=DAILY;UNTIL=19971224'];
        yield 'signed numbers' => ['FREQ=MONTHLY;BYMONTHDAY=+1,-1', 'FREQ=MONTHLY;BYMONTHDAY=1,-1'];
        yield 'a single instance' => ['FREQ=DAILY;COUNT=1', 'FREQ=DAILY;COUNT=1'];
        yield 'one plain weekday, weekly' => ['FREQ=WEEKLY;BYDAY=MO', 'FREQ=WEEKLY;BYDAY=MO'];
        yield 'one plain weekday in week 20' => ['FREQ=YEARLY;BYWEEKNO=20;BYDAY=MO', 'FREQ=YEARLY;BYDAY=MO;BYWEEKNO=20'];
    }

    #[Test]
    public function theConstructorKeepsWhatItIsGiven(): void
    {
        $rule = new RecurrenceRule(
            frequency: Frequency::Monthly,
            interval: 2,
            until: Moment::parse('20271231'),
            byDay: [new WeekdayNum(Weekday::Friday, -1)],
            weekStart: Weekday::Sunday,
        );

        self::assertSame(Frequency::Monthly, $rule->frequency);
        self::assertSame(2, $rule->interval);
        self::assertNull($rule->count);
        self::assertSame('20271231', $rule->until?->format());
        self::assertSame('FREQ=MONTHLY;UNTIL=20271231;INTERVAL=2;BYDAY=-1FR;WKST=SU', $rule->format());
    }

    #[Test]
    public function untilIsWrittenInUtcWhenDtstartHasAZone(): void
    {
        $zoned = RecurrenceRule::parse('FREQ=DAILY;UNTIL=20261224T090000');
        $sao = TimeZone::named('America/Sao_Paulo');

        self::assertSame('FREQ=DAILY;UNTIL=20261224T120000Z', $zoned->format($sao), 'floating read on the zone of DTSTART');
        self::assertSame('FREQ=DAILY;UNTIL=20261224T090000', $zoned->format(TimeZone::floating()));
        self::assertSame('FREQ=DAILY;UNTIL=20261224T090000', $zoned->format());
        self::assertSame('FREQ=DAILY;UNTIL=20261224', RecurrenceRule::parse('FREQ=DAILY;UNTIL=20261224')->format($sao), 'a date stays a date');
        $local = new RecurrenceRule(frequency: Frequency::Daily, until: Moment::parse('20261224T090000', $sao));
        self::assertSame('FREQ=DAILY;UNTIL=20261224T120000Z', $local->format(), 'a zoned UNTIL is written in UTC');
        self::assertSame('FREQ=DAILY;UNTIL=20261224T090000Z', RecurrenceRule::parse('FREQ=DAILY;UNTIL=20261224T090000Z')->format($sao));
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalid')]
    public function aRuleTheRfcForbidsIsRefused(string $text, string $reason): void
    {
        $this->expectException(InvalidRuleException::class);
        $this->expectExceptionMessage('[CAL_4920] The recurrence rule is not valid: ' . $reason . '.');

        RecurrenceRule::parse($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'no FREQ' => ['INTERVAL=2', 'FREQ is required'];
        yield 'an unknown FREQ' => ['FREQ=FORTNIGHTLY', 'FREQ is SECONDLY, MINUTELY, HOURLY, DAILY, WEEKLY, MONTHLY or YEARLY'];
        yield 'COUNT with UNTIL' => ['FREQ=DAILY;COUNT=2;UNTIL=20261224', 'COUNT and UNTIL exclude each other'];
        yield 'INTERVAL 0' => ['FREQ=DAILY;INTERVAL=0', 'INTERVAL takes integers from 1 to 2147483647'];
        yield 'COUNT 0' => ['FREQ=DAILY;COUNT=0', 'COUNT takes integers from 1 to 2147483647'];
        yield 'INTERVAL too large' => ['FREQ=DAILY;INTERVAL=2147483648', 'INTERVAL takes integers from 1 to 2147483647'];
        yield 'COUNT too large' => ['FREQ=DAILY;COUNT=9999999999', 'COUNT takes integers from 1 to 2147483647'];
        yield 'a negative INTERVAL' => ['FREQ=DAILY;INTERVAL=-1', 'INTERVAL is not a positive integer'];
        yield 'a part twice' => ['FREQ=DAILY;FREQ=WEEKLY', 'FREQ appears more than once'];
        yield 'an unknown part' => ['FREQ=DAILY;RSCALE=GREGORIAN', 'a rule part is not one of RFC 5545'];
        yield 'an empty part' => ['FREQ=DAILY;;COUNT=2', 'rule part 2 is not NAME=VALUE'];
        yield 'a trailing semicolon' => ['FREQ=DAILY;', 'rule part 2 is not NAME=VALUE'];
        yield 'no value' => ['FREQ=DAILY;COUNT=', 'rule part 2 is not NAME=VALUE'];
        yield 'no equals sign' => ['FREQ', 'rule part 1 is not NAME=VALUE'];
        yield 'two equals signs' => ['FREQ=DAILY=1', 'rule part 1 is not NAME=VALUE'];
        yield 'BYSECOND 60' => ['FREQ=MINUTELY;BYSECOND=60', 'BYSECOND takes integers from 0 to 59'];
        yield 'BYMINUTE 60' => ['FREQ=HOURLY;BYMINUTE=60', 'BYMINUTE takes integers from 0 to 59'];
        yield 'BYHOUR 24' => ['FREQ=DAILY;BYHOUR=24', 'BYHOUR takes integers from 0 to 23'];
        yield 'BYHOUR negative' => ['FREQ=DAILY;BYHOUR=-1', 'BYHOUR takes integers from 0 to 23'];
        yield 'BYMONTHDAY 0' => ['FREQ=MONTHLY;BYMONTHDAY=0', 'BYMONTHDAY takes integers from -31 to 31, zero excluded'];
        yield 'BYMONTHDAY 32' => ['FREQ=MONTHLY;BYMONTHDAY=32', 'BYMONTHDAY takes integers from -31 to 31, zero excluded'];
        yield 'BYYEARDAY 367' => ['FREQ=YEARLY;BYYEARDAY=-367', 'BYYEARDAY takes integers from -366 to 366, zero excluded'];
        yield 'BYWEEKNO 54' => ['FREQ=YEARLY;BYWEEKNO=54', 'BYWEEKNO takes integers from -53 to 53, zero excluded'];
        yield 'BYMONTH 13' => ['FREQ=YEARLY;BYMONTH=13', 'BYMONTH takes integers from 1 to 12'];
        yield 'BYMONTH 0' => ['FREQ=YEARLY;BYMONTH=0', 'BYMONTH takes integers from 1 to 12'];
        yield 'BYSETPOS 0' => ['FREQ=MONTHLY;BYDAY=MO;BYSETPOS=0', 'BYSETPOS takes integers from -366 to 366, zero excluded'];
        yield 'not a number' => ['FREQ=MONTHLY;BYMONTHDAY=1,x', 'BYMONTHDAY is not a list of integers'];
        yield 'too many digits' => ['FREQ=MONTHLY;BYMONTHDAY=0001', 'BYMONTHDAY is not a list of integers'];
        yield 'an ordinal BYDAY on WEEKLY' => ['FREQ=WEEKLY;BYDAY=1MO', 'an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO'];
        yield 'an ordinal BYDAY on DAILY' => ['FREQ=DAILY;BYDAY=-1MO', 'an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO'];
        yield 'an ordinal BYDAY with BYWEEKNO' => ['FREQ=YEARLY;BYWEEKNO=1;BYDAY=1MO', 'an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO'];
        yield 'an ordinal BYDAY before a plain one, with BYWEEKNO' => ['FREQ=YEARLY;BYWEEKNO=1;BYDAY=1MO,TU', 'an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO'];
        yield 'BYMONTHDAY on WEEKLY' => ['FREQ=WEEKLY;BYMONTHDAY=1', 'BYMONTHDAY does not go with FREQ=WEEKLY'];
        yield 'BYYEARDAY on DAILY' => ['FREQ=DAILY;BYYEARDAY=1', 'BYYEARDAY does not go with FREQ=DAILY, WEEKLY or MONTHLY'];
        yield 'BYYEARDAY on WEEKLY' => ['FREQ=WEEKLY;BYYEARDAY=1', 'BYYEARDAY does not go with FREQ=DAILY, WEEKLY or MONTHLY'];
        yield 'BYYEARDAY on MONTHLY' => ['FREQ=MONTHLY;BYYEARDAY=1', 'BYYEARDAY does not go with FREQ=DAILY, WEEKLY or MONTHLY'];
        yield 'BYWEEKNO on MONTHLY' => ['FREQ=MONTHLY;BYWEEKNO=1', 'BYWEEKNO needs FREQ=YEARLY'];
        yield 'BYSETPOS alone' => ['FREQ=MONTHLY;BYSETPOS=1', 'BYSETPOS needs another BYxxx rule part'];
        yield 'an unknown WKST' => ['FREQ=WEEKLY;WKST=XX', 'WKST is MO, TU, WE, TH, FR, SA or SU'];
        yield 'a bad UNTIL' => ['FREQ=DAILY;UNTIL=2026-12-24', 'UNTIL is neither DATE nor DATE-TIME text'];
        yield 'a NUL byte in UNTIL' => ["FREQ=DAILY;UNTIL=20261224\0;WKST=MO", 'UNTIL is neither DATE nor DATE-TIME text'];
        yield 'a NUL byte in BYDAY' => ["FREQ=MONTHLY;BYDAY=M\0O", 'a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU'];
        yield 'a bad BYDAY' => ['FREQ=MONTHLY;BYDAY=FRIDAY', 'a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU'];
        yield 'BYDAY with a sign and no number' => ['FREQ=MONTHLY;BYDAY=+FR', 'a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU'];
        yield 'BYDAY 0' => ['FREQ=MONTHLY;BYDAY=0FR', 'a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU'];
        yield 'BYDAY 00' => ['FREQ=MONTHLY;BYDAY=00FR', 'a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU'];
        yield 'BYDAY 54' => ['FREQ=YEARLY;BYDAY=54FR', 'a BYDAY ordinal runs from -53 to 53'];
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedRulePartIsDataNotText(): void
    {
        try {
            RecurrenceRule::parse('FREQ=DAILY;RSCALE=GREGORIAN');
            self::fail('refused');
        } catch (InvalidRuleException $error) {
            self::assertSame('RSCALE', $error->part);
            self::assertStringNotContainsString('RSCALE', $error->getMessage());
        }

        try {
            RecurrenceRule::parse('FREQ=DAILY;;COUNT=2');
            self::fail('refused');
        } catch (InvalidRuleException $error) {
            self::assertSame(2, $error->position);
        }
    }

    #[Test]
    public function setPositionsTakeAnyOtherPart(): void
    {
        foreach (['BYSECOND=1', 'BYMINUTE=1', 'BYHOUR=1', 'BYDAY=MO', 'BYMONTHDAY=1', 'BYYEARDAY=1', 'BYWEEKNO=1', 'BYMONTH=1'] as $part) {
            self::assertSame([1], RecurrenceRule::parse('FREQ=YEARLY;BYSETPOS=1;' . $part)->bySetPos, $part);
        }

        self::assertSame([-366, 366], RecurrenceRule::parse('FREQ=YEARLY;BYYEARDAY=-366,366')->byYearDay);
        self::assertSame([-53, 53], array_map(static fn(WeekdayNum $day): int => $day->ordinal, RecurrenceRule::parse('FREQ=YEARLY;BYDAY=-53MO,53MO')->byDay));
        self::assertSame(2147483647, RecurrenceRule::parse('FREQ=DAILY;INTERVAL=2147483647')->interval);
        self::assertSame(2147483647, RecurrenceRule::parse('FREQ=DAILY;COUNT=2147483647')->count);
    }

    #[Test]
    public function weekdaysAndFrequenciesKnowTheirOrder(): void
    {
        self::assertSame([0, 1, 2, 3, 4, 5, 6], array_map(static fn(Frequency $frequency): int => $frequency->rank(), Frequency::cases()));
        self::assertSame([0, 1, 2, 3, 4, 5, 6], array_map(static fn(Weekday $weekday): int => $weekday->index(), Weekday::cases()));
        self::assertSame(Weekday::Monday, Weekday::ofIndex(7));
        self::assertSame(Weekday::Sunday, Weekday::ofIndex(-1));
        self::assertSame([Weekday::Tuesday, Weekday::Saturday], [Weekday::ofIndex(8), Weekday::ofIndex(-9)]);
        self::assertSame('-1FR', WeekdayNum::parse('-1fr')->format());
        self::assertSame('20MO', WeekdayNum::parse('+20MO')->format());
        self::assertSame('SU', WeekdayNum::parse('SU')->format());
        self::assertSame(-53, (new WeekdayNum(Weekday::Monday, -53))->ordinal);
        self::assertSame([0, 'TH'], [(new WeekdayNum(Weekday::Thursday))->ordinal, (new WeekdayNum(Weekday::Thursday))->format()], 'every Thursday of the period');
    }

    #[Test]
    public function theConstructorRefusesWrongTypesInItsLists(): void
    {
        $this->expectException(\TypeError::class);

        /** @phpstan-ignore argument.type (the type the constructor must refuse) */
        new RecurrenceRule(frequency: Frequency::Daily, byHour: ['9']);
    }
}
