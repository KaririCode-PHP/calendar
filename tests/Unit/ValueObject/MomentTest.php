<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\Exception\InvalidPeriodException;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Moment::class)]
final class MomentTest extends TestCase
{
    #[Test]
    public function aZonedTimeKeepsItsWallClockAndItsZone(): void
    {
        $moment = Moment::of(new DateTimeImmutable('2026-12-21 09:00', new DateTimeZone('America/Sao_Paulo')));

        self::assertSame('20261221T090000', $moment->format());
        self::assertSame('America/Sao_Paulo', $moment->zone->id);
        self::assertFalse($moment->isDate);
        self::assertFalse($moment->isFloating());
        self::assertSame(1797854400, $moment->timestamp());
        self::assertSame('2026-12-21T09:00:00-03:00', $moment->dateTime()->format(DATE_ATOM));
        self::assertSame('20261221T120000Z', $moment->inUtc()->format());
        self::assertSame(20808, $moment->day());
    }

    #[Test]
    public function aFloatingTimeIsPlacedOnTheZoneTheCallerNames(): void
    {
        $moment = Moment::floating(new DateTimeImmutable('2026-12-21 09:00', new DateTimeZone('Asia/Tokyo')));

        self::assertSame('20261221T090000', $moment->format());
        self::assertTrue($moment->isFloating());
        self::assertSame('2026-12-21T09:00:00+00:00', $moment->dateTime()->format(DATE_ATOM), 'on UTC when no zone is named');
        self::assertSame('2026-12-21T09:00:00-03:00', $moment->dateTime(TimeZone::named('America/Sao_Paulo'))->format(DATE_ATOM));
        self::assertSame(1797854400, $moment->timestamp(TimeZone::named('America/Sao_Paulo')));
    }

    #[Test]
    public function aDateIsADayWithoutTime(): void
    {
        $date = Moment::date(year: 2026, month: 12, day: 25);

        self::assertTrue($date->isDate);
        self::assertTrue($date->isFloating());
        self::assertSame('20261225', $date->format());
        self::assertSame($date->day(), Moment::onDay($date->day())->day());
        self::assertTrue($date->equals(Moment::parse('20261225')));
        self::assertFalse($date->equals(Moment::parse('20261225T000000')), 'a date is not midnight');
        self::assertSame('2026-12-25T00:00:00-03:00', $date->dateTime(TimeZone::named('America/Sao_Paulo'))->format(DATE_ATOM));
    }

    #[Test]
    public function iCalendarTextIsParsedInItsThreeForms(): void
    {
        self::assertTrue(Moment::parse('20261221T090000Z')->zone->isUtc());
        self::assertTrue(Moment::parse('20261221T090000')->isFloating());
        self::assertSame('Europe/Lisbon', Moment::parse('20261221T090000', TimeZone::named('Europe/Lisbon'))->zone->id);
        self::assertTrue(Moment::parse('20261221T090000Z', TimeZone::named('Europe/Lisbon'))->zone->isUtc(), 'Z wins over the zone given');
        self::assertSame('20261221T235959Z', Moment::parse('20261221T235959Z')->format());
        self::assertSame('00010101', Moment::parse('00010101')->format());
        self::assertSame('99991231T235959', Moment::parse('99991231T235959')->format());
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function textOutOfTheGrammarIsRefused(string $text, string $rule): void
    {
        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('[CAL_4940] The period is not valid: ' . $rule . '.');

        Moment::parse($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformed(): iterable
    {
        $grammar = 'the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5)';
        $clock = 'the text names no time of day';

        yield 'separators' => ['2026-12-21', $grammar];
        yield 'a short time' => ['20261221T0900', $grammar];
        yield 'a trailing new line' => ["20261221\n", $grammar];
        yield 'a NUL byte after the date' => ["20261221\0", $grammar];
        yield 'a NUL byte in the time' => ["20261221T0900\x00Z", $grammar];
        yield 'hour 24' => ['20261221T240000', $clock];
        yield 'minute 60' => ['20261221T096000', $clock];
        yield 'leap second' => ['20261221T235960', $clock];
        yield 'an offset' => ['20261221T090000-0300', $grammar];
        yield 'lowercase z' => ['20261221T090000z', $grammar];
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDateThatDoesNotExistIsRefused(): void
    {
        foreach (['20260230', '20261301', '20260001', '20260100', '20250229'] as $text) {
            try {
                Moment::parse($text);
                self::fail($text);
            } catch (InvalidPeriodException $error) {
                self::assertSame('[CAL_4940] The period is not valid: the year, the month and the day name no date of the calendar.', $error->getMessage());
            }
        }

        self::assertSame('20240229', Moment::date(year: 2024, month: 2, day: 29)->format());
    }

    #[Test]
    public function timesRunFromTheYearOneToTheYear9999(): void
    {
        self::assertSame('00010101T000000', Moment::local(-62135596800, TimeZone::floating())->format());
        self::assertSame('99991231T235959', Moment::local(253402300799, TimeZone::floating())->format());

        foreach ([-62135596801, 253402300800] as $wall) {
            try {
                Moment::local($wall, TimeZone::floating());
                self::fail((string) $wall);
            } catch (InvalidPeriodException $error) {
                self::assertSame('[CAL_4940] The period is not valid: times run from the year 1 to the year 9999.', $error->getMessage());
            }
        }
    }

    #[Test]
    public function equalMomentsShareWallClockFormAndZone(): void
    {
        $lisbon = Moment::parse('20261221T090000', TimeZone::named('Europe/Lisbon'));

        self::assertTrue($lisbon->equals(Moment::parse('20261221T090000', TimeZone::named('Europe/Lisbon'))));
        self::assertFalse($lisbon->equals(Moment::parse('20261221T090000Z')), 'same instant, another zone');
        self::assertFalse($lisbon->equals(Moment::parse('20261221T090001', TimeZone::named('Europe/Lisbon'))));
    }

    #[Test]
    public function aFixedOffsetBecomesAZoneOfItsOwn(): void
    {
        $moment = Moment::of(new DateTimeImmutable('2026-12-21T09:00:00+05:30'));

        self::assertSame('UTC+05:30', $moment->zone->id);
        self::assertSame('2026-12-21T09:00:00+05:30', $moment->dateTime()->format(DATE_ATOM));
    }
}
