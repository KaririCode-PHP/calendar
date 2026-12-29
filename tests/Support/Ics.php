<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Period;

/** Builders the tests share: streams, times and windows. */
final class Ics
{
    /** A VCALENDAR around the lines given, joined by CRLF. */
    public static function calendar(string ...$lines): string
    {
        return self::lines(...['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//KaririCode//Tests//EN', ...$lines, 'END:VCALENDAR']);
    }

    /** A VEVENT with UID and DTSTAMP around the lines given. */
    public static function event(string ...$lines): string
    {
        return self::lines(...['BEGIN:VEVENT', 'UID:event@example.com', 'DTSTAMP:20261201T120000Z', ...$lines, 'END:VEVENT']);
    }

    public static function lines(string ...$lines): string
    {
        return implode("\r\n", $lines) . "\r\n";
    }

    /** A rule that names every second of every day of a year: 31.5 million times in one period. */
    public static function everySecondOfTheYear(): string
    {
        return 'FREQ=YEARLY;BYDAY=MO,TU,WE,TH,FR,SA,SU;BYHOUR=' . implode(',', range(0, 23)) . ';BYMINUTE=' . implode(',', range(0, 59)) . ';BYSECOND=' . implode(',', range(0, 59));
    }

    /** A time on an IANA zone, "Y-m-d H:i[:s]". */
    public static function at(string $time, string $zone = 'America/New_York'): Moment
    {
        return Moment::of(new DateTimeImmutable($time, new DateTimeZone($zone)));
    }

    public static function window(string $from, string $to, string $zone = 'UTC'): Period
    {
        return new Period(new DateTimeImmutable($from, new DateTimeZone($zone)), new DateTimeImmutable($to, new DateTimeZone($zone)));
    }
}
