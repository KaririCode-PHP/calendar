<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\Exception\UnknownTimeZoneException;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeZone::class)]
final class TimeZoneTest extends TestCase
{
    /** 2026-03-08 07:00:00Z: New York moves its clocks from 02:00 EST to 03:00 EDT. */
    private const int SPRING = 1772953200;

    /** 2026-11-01 06:00:00Z: New York moves its clocks from 02:00 EDT back to 01:00 EST. */
    private const int AUTUMN = 1793512800;

    #[Test]
    public function aNamedZoneIsMatchedWithoutRegardToCaseAndKeepsItsCanonicalName(): void
    {
        $zone = TimeZone::named('america/new_york');

        self::assertSame('America/New_York', $zone->id);
        self::assertTrue($zone->hasRules());
        self::assertFalse($zone->isUtc());
        self::assertFalse($zone->isFloating());
        self::assertSame(-18000, $zone->offsetAt(self::SPRING - 1));
        self::assertSame(-14400, $zone->offsetAt(self::SPRING));
        self::assertSame('US/Eastern', TimeZone::named('US/Eastern')->id, 'a link of the database is a name of its own');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUnknownNameIsRefused(): void
    {
        try {
            TimeZone::named('Eastern Standard Time');
            self::fail('refused');
        } catch (UnknownTimeZoneException $error) {
            self::assertSame('[CAL_4941] The time zone is neither in the IANA database nor defined by the stream.', $error->getMessage());
            self::assertSame('Eastern Standard Time', $error->timeZone, 'the id is data, not text of the message');
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameWithANulByteIsRefused(): void
    {
        $this->expectException(UnknownTimeZoneException::class);
        $this->expectExceptionMessage('[CAL_4941] The time zone is neither in the IANA database nor defined by the stream.');

        TimeZone::named("Europe/Lisbon\0");
    }

    #[Test]
    public function aWallTimeInsideAGapHasNoInstantAndIsReadOnTheOffsetBefore(): void
    {
        $zone = TimeZone::named('America/New_York');
        $wall = self::SPRING - 18000 + 1800;

        self::assertNull($zone->instant($wall), '02:30 does not exist on 2026-03-08');
        self::assertSame($wall + 18000, $zone->lenientInstant($wall), '02:30 EST, which the clock shows as 03:30 EDT');
        self::assertSame(self::SPRING - 3600, $zone->instant(self::SPRING - 18000 - 3600), '01:00 EST exists');
    }

    #[Test]
    public function aWallTimeInsideAnOverlapTakesTheFirstInstant(): void
    {
        $zone = TimeZone::named('America/New_York');
        $wall = self::AUTUMN - 14400 - 1800;

        self::assertSame($wall + 14400, $zone->instant($wall), '01:30 EDT, not 01:30 EST');
        self::assertSame($wall + 14400, $zone->lenientInstant($wall));
        self::assertSame($wall, $zone->wall($wall + 14400));
        self::assertSame($wall, $zone->wall($wall + 18000), 'the second 01:30 reads the same on the wall');
    }

    #[Test]
    public function aWallTimeLessThanADayAfterAChangeTakesTheNewOffset(): void
    {
        $zone = TimeZone::named('America/New_York');
        $spring = self::SPRING - 18000 + 10 * 3600;
        $autumn = self::AUTUMN - 14400 + 10 * 3600;

        self::assertSame([self::SPRING + 9 * 3600, self::SPRING + 9 * 3600], [$zone->instant($spring), $zone->lenientInstant($spring)], '2026-03-08 12:00 EDT');
        self::assertSame([self::AUTUMN + 11 * 3600, self::AUTUMN + 11 * 3600], [$zone->instant($autumn), $zone->lenientInstant($autumn)], '2026-11-01 12:00 EST');
    }

    #[Test]
    public function utcFloatingAndFixedZonesMapWallTimesOneToOne(): void
    {
        $fixed = TimeZone::fixed(-10800);

        self::assertSame('UTC', TimeZone::utc()->id);
        self::assertTrue(TimeZone::utc()->isUtc());
        self::assertFalse(TimeZone::utc()->hasRules());
        self::assertSame('', TimeZone::floating()->id);
        self::assertTrue(TimeZone::floating()->isFloating());
        self::assertFalse(TimeZone::floating()->hasRules());
        self::assertSame('UTC-03:00', $fixed->id);
        self::assertTrue($fixed->hasRules());
        self::assertSame(100 + 10800, $fixed->instant(100));
        self::assertSame(100, TimeZone::utc()->instant(100));
        self::assertSame(100, TimeZone::floating()->lenientInstant(100));
        self::assertSame('UTC+05:30:15', TimeZone::fixed(19815)->id);
        self::assertSame(['UTC+00:00', 'UTC-00:00:01', 'UTC+00:59'], [TimeZone::fixed(0)->id, TimeZone::fixed(-1)->id, TimeZone::fixed(3540)->id]);
        self::assertSame([], $fixed->transitions(0, 10_000_000));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFixedOffsetBeyondADayIsRefused(): void
    {
        self::assertSame('UTC-23:59:59', TimeZone::fixed(-86399)->id);

        try {
            TimeZone::fixed(86400);
            self::fail('refused');
        } catch (UnknownTimeZoneException $error) {
            self::assertSame('[CAL_4941] A fixed time zone is at most 23:59:59 east or west of UTC.', $error->getMessage());
            self::assertSame(86400, $error->offset);
        }
    }

    #[Test]
    public function aDefinedZoneReadsItsTransitions(): void
    {
        $zone = TimeZone::defined('Brasilia', -10800, [[1000, -7200], [2000, -10800], [3000, -7200]]);

        self::assertSame('Brasilia', $zone->id);
        self::assertTrue($zone->hasRules());
        self::assertSame(-10800, $zone->offsetAt(999));
        self::assertSame(-7200, $zone->offsetAt(1000));
        self::assertSame(-7200, $zone->offsetAt(1999));
        self::assertSame(-10800, $zone->offsetAt(2000));
        self::assertSame(-7200, $zone->offsetAt(99_999));
        self::assertSame([[1000, -10800, -7200], [2000, -7200, -10800]], $zone->transitions(500, 2500));
        self::assertSame([[2000, -7200, -10800], [3000, -10800, -7200]], $zone->transitions(2000, 3000));
        self::assertSame('2026-12-17T09:00:00-03:00', TimeZone::defined('Brasilia', -10800, [])->dateTime(1797508800)->format(DATE_ATOM));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDefinedZoneRefusesTransitionsOutOfOrderOrOutOfRange(): void
    {
        $refusals = [
            [[[2000, 0], [1000, 3600]], '[CAL_4941] A time zone the stream defines lists its transitions out of order.'],
            [[[1000, 90_000]], '[CAL_4941] A time zone the stream defines has an offset beyond 23:59:59 east or west of UTC.'],
        ];

        foreach ($refusals as [$transitions, $message]) {
            try {
                TimeZone::defined('Bad', 0, $transitions);
                self::fail('refused');
            } catch (UnknownTimeZoneException $error) {
                self::assertSame($message, $error->getMessage());
                self::assertSame('Bad', $error->timeZone);
            }
        }

        try {
            TimeZone::defined("Bad\xFF", 0, []);
            self::fail('a TZID that is not UTF-8');
        } catch (UnknownTimeZoneException $error) {
            self::assertSame('[CAL_4941] The id of a time zone the stream defines is not UTF-8.', $error->getMessage());
            self::assertSame('', $error->timeZone, 'bytes that are not UTF-8 are not kept');
        }

        self::assertSame(-86399, TimeZone::defined('Edge', 86399, [[0, -86399]])->offsetAt(0), 'a day less a second either way');
        $this->expectException(UnknownTimeZoneException::class);
        $this->expectExceptionMessage('has an offset beyond 23:59:59');
        TimeZone::defined('Bad', -90_000, []);
    }

    #[Test]
    public function changesOneSecondApartAreEachATransition(): void
    {
        $zone = TimeZone::defined('Twice', 0, [[100, 3600], [101, 0]]);

        self::assertSame([[100, 0, 3600], [101, 3600, 0]], $zone->transitions(0, 200));
        self::assertSame([[101, 3600, 0]], $zone->transitions(101, 200), 'the offset before the window is the one of its first second');
        self::assertSame([], $zone->transitions(102, 200));
    }

    #[Test]
    public function aPhpZoneMapsToUtcToItsNameOrToAFixedOffset(): void
    {
        self::assertTrue(TimeZone::of(new DateTimeZone('UTC'))->isUtc());
        self::assertTrue(TimeZone::of(new DateTimeZone('+00:00'))->isUtc());
        self::assertTrue(TimeZone::of(new DateTimeZone('Z'))->isUtc());
        self::assertSame('America/Sao_Paulo', TimeZone::of(new DateTimeZone('America/Sao_Paulo'))->id);
        self::assertSame('UTC+03:00', TimeZone::of(new DateTimeZone('+03:00'))->id);
        self::assertSame('UTC-04:00', TimeZone::of(new DateTimeZone('-0400'))->id);
    }

    #[Test]
    public function anInstantIsShownOnTheZonesClock(): void
    {
        self::assertSame('2026-12-17T07:00:00-03:00 America/Sao_Paulo', TimeZone::named('America/Sao_Paulo')->dateTime(1797501600)->format('c e'));
        self::assertSame('2026-12-17T10:00:00+00:00', TimeZone::utc()->dateTime(1797501600)->format(DATE_ATOM));
        self::assertSame('2026-12-17T07:00:00-03:00', TimeZone::fixed(-10800)->dateTime(1797501600)->format(DATE_ATOM));
    }

    #[Test]
    public function equalZonesAreZonesOfTheSameKindAndRules(): void
    {
        self::assertTrue(TimeZone::named('Europe/Lisbon')->equals(TimeZone::named('europe/lisbon')));
        self::assertFalse(TimeZone::named('Europe/Lisbon')->equals(TimeZone::named('Europe/London')));
        self::assertFalse(TimeZone::utc()->equals(TimeZone::floating()));
        self::assertFalse(TimeZone::fixed(3600)->equals(TimeZone::fixed(7200)));
        self::assertFalse(TimeZone::defined('A', 0, [])->equals(TimeZone::defined('A', 0, [[10, 3600]])));
        self::assertTrue(TimeZone::defined('A', 0, [[10, 3600]])->equals(TimeZone::defined('A', 0, [[10, 3600]])));
    }

    #[Test]
    public function aNamedZoneListsItsTransitionsWithTheOffsetsAround(): void
    {
        $transitions = TimeZone::named('America/New_York')->transitions(self::SPRING - 86400, self::AUTUMN + 86400);

        self::assertSame([[self::SPRING, -18000, -14400], [self::AUTUMN, -14400, -18000]], $transitions);
        self::assertSame([], TimeZone::named('America/Sao_Paulo')->transitions(self::SPRING, self::AUTUMN), 'no daylight time since 2019');
        self::assertSame([[self::SPRING, -18000, -14400]], TimeZone::named('America/New_York')->transitions(self::SPRING, self::SPRING));
        self::assertSame(-14400, TimeZone::named('America/New_York')->offsetAt((new DateTimeImmutable('2150-07-01T00:00:00Z'))->getTimestamp()), 'far ahead, by the rule of the database');
    }
}
