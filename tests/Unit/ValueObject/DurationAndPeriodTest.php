<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\ValueObject;

use DateTimeImmutable;
use KaririCode\Calendar\Exception\InvalidPeriodException;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Period;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Duration::class)]
#[CoversClass(Period::class)]
final class DurationAndPeriodTest extends TestCase
{
    #[Test]
    #[DataProvider('durations')]
    public function aDurationIsReadAndWrittenInTheFormOfRfc5545(string $text, int $days, int $seconds, string $canonical): void
    {
        $duration = Duration::parse($text);

        self::assertSame([$days, $seconds], [$duration->days, $duration->seconds]);
        self::assertSame($canonical, $duration->format());
        self::assertSame($canonical, Duration::parse($canonical)->format());
    }

    /**
     * @return iterable<string, array{string, int, int, string}>
     */
    public static function durations(): iterable
    {
        yield 'weeks' => ['P2W', 14, 0, 'P2W'];
        yield 'days' => ['P3D', 3, 0, 'P3D'];
        yield 'seven days' => ['P7D', 7, 0, 'P1W'];
        yield 'zero days' => ['P0D', 0, 0, 'P0D'];
        yield 'zero time' => ['PT0S', 0, 0, 'P0D'];
        yield 'hours and minutes' => ['PT1H30M', 0, 5400, 'PT1H30M'];
        yield 'all parts' => ['P1DT2H3M4S', 1, 7384, 'P1DT2H3M4S'];
        yield 'minutes only' => ['PT90M', 0, 5400, 'PT1H30M'];
        yield 'seconds only' => ['PT45S', 0, 45, 'PT45S'];
        yield 'a second short of an hour' => ['PT3599S', 0, 3599, 'PT59M59S'];
        yield 'an hour of seconds' => ['PT3600S', 0, 3600, 'PT1H'];
        yield 'hour and second' => ['PT1H5S', 0, 3605, 'PT1H5S'];
        yield 'a sign' => ['+P1D', 1, 0, 'P1D'];
        yield 'lowercase' => ['pt15m', 0, 900, 'PT15M'];
        yield 'days and minutes' => ['P1DT15M', 1, 900, 'P1DT15M'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformedDurations')]
    public function aDurationOutOfTheGrammarIsRefused(string $text): void
    {
        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('[CAL_4940] The period is not valid: the text is not a duration of RFC 5545 §3.3.6.');

        Duration::parse($text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedDurations(): iterable
    {
        yield 'empty' => [''];
        yield 'P alone' => ['P'];
        yield 'sign and P' => ['+P'];
        yield 'T without time' => ['P1DT'];
        yield 'PT alone' => ['PT'];
        yield 'negative' => ['-PT15M'];
        yield 'weeks with days' => ['P1W2D'];
        yield 'out of order' => ['PT15M1H'];
        yield 'a fraction' => ['PT1.5H'];
        yield 'a trailing new line' => ["P1D\n"];
        yield 'a NUL byte' => ["P1D\0"];
    }

    #[Test]
    public function aDurationIsNotNegativeNorBeyondItsBounds(): void
    {
        self::assertTrue((new Duration())->isZero());
        self::assertFalse((new Duration(seconds: 1))->isZero());
        self::assertFalse((new Duration(days: 1))->isZero());
        self::assertSame('P999998D', (new Duration(days: 999_998))->format());
        self::assertSame('P142857W', (new Duration(days: 999_999))->format());
        self::assertSame('PT277777H46M39S', (new Duration(seconds: 999_999_999))->format(), 'the most seconds');

        foreach ([[-1, 0], [0, -1], [1_000_000, 0], [0, 1_000_000_000]] as [$days, $seconds]) {
            try {
                new Duration(days: $days, seconds: $seconds);
                self::fail($days . ' ' . $seconds);
            } catch (InvalidPeriodException $error) {
                self::assertSame('[CAL_4940] The period is not valid: a duration counts from 0 to 999999 days and from 0 to 999999999 seconds.', $error->getMessage());
            }
        }

        $this->expectException(InvalidPeriodException::class);
        Duration::parse('PT999999999H');
    }

    #[Test]
    public function aPeriodRunsFromItsStartUpToItsEnd(): void
    {
        $nine = Period::between(32400, 36000);
        $ten = Period::between(36000, 39600);
        $instant = Period::between(36000, 36000);

        self::assertSame(3600, $nine->seconds());
        self::assertFalse($nine->isEmpty());
        self::assertTrue($instant->isEmpty());
        self::assertFalse($nine->overlaps($ten), 'touching is not overlapping');
        self::assertFalse($ten->overlaps($nine), 'either way');
        self::assertTrue($nine->overlaps(Period::between(33000, 33000)), 'an instant inside');
        self::assertTrue(Period::between(33000, 33000)->overlaps($nine));
        self::assertTrue($nine->overlaps(Period::between(35999, 36001)));
        self::assertTrue($ten->overlaps($instant), 'an instant at the start lies inside');
        self::assertTrue($instant->overlaps($ten));
        self::assertFalse($nine->overlaps($instant), 'an instant at the end lies outside');
        self::assertFalse($instant->overlaps($nine));
        self::assertTrue($instant->overlaps(Period::between(36000, 36000)));
        self::assertFalse($instant->overlaps(Period::between(36001, 36001)));
        self::assertTrue($nine->contains(new DateTimeImmutable('@32400')));
        self::assertFalse($nine->contains(new DateTimeImmutable('@36000')));
        self::assertNull($nine->intersection($ten));
        $shared = $nine->intersection(Period::between(30000, 34000));
        self::assertNotNull($shared);
        self::assertSame([32400, 34000], [$shared->start->getTimestamp(), $shared->end->getTimestamp()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPeriodThatEndsBeforeItStartsIsRefused(): void
    {
        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('[CAL_4940] The period is not valid: it ends before it starts.');

        Period::between(60, 59);
    }
}
