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
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The walk against python-dateutil, the reference most iCalendar code
 * relies on: 320 random rules of every frequency and part, with the times
 * dateutil gives (tests/Fixture/Dateutil/generate.py). The walk starts at
 * DTSTART, as dateutil does, and also from a point inside the window, which
 * must give the same times from that point on.
 */
#[CoversClass(Walker::class)]
#[CoversClass(Plan::class)]
#[CoversClass(DayMatcher::class)]
#[CoversClass(DirectDays::class)]
#[CoversClass(Stepper::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(Civil::class)]
#[CoversClass(Budget::class)]
final class DateutilTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../../Fixture/Dateutil/rrule.json';

    /**
     * @param list<string> $times
     */
    #[Test]
    #[DataProvider('cases')]
    public function theWalkGivesTheTimesOfDateutil(string $rule, string $start, string $until, array $times): void
    {
        self::assertSame($times, self::walk($rule, $start, $until, null));
    }

    /**
     * @param list<string> $times
     */
    #[Test]
    #[DataProvider('cases')]
    public function aWalkStartedInsideTheWindowGivesTheSameTimesFromThere(string $rule, string $start, string $until, array $times): void
    {
        if ($times === []) {
            self::assertSame([], self::walk($rule, $start, $until, $until));

            return;
        }

        $middle = $times[intdiv(count($times), 2)];
        $expected = array_values(array_filter($times, static fn(string $time): bool => $time >= $middle));

        self::assertSame($expected, array_slice(self::walk($rule, $start, $until, $middle), 0, count($expected)));
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function cases(): iterable
    {
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        self::assertIsArray($fixture['cases']);

        foreach ($fixture['cases'] as $index => $case) {
            self::assertIsArray($case);
            /** @var array{rule: string, start: string, until: string, times: list<string>} $case */
            yield sprintf('#%03d %s from %s', (int) $index, $case['rule'], $case['start']) => [$case['rule'], $case['start'], $case['until'], $case['times']];
        }
    }

    /**
     * @return list<string>
     */
    private static function walk(string $rule, string $start, string $until, ?string $from): array
    {
        $startWall = Moment::parse($start)->wall;
        $fromWall = $from === null ? $startWall : Moment::parse($from)->wall;
        $walker = new Walker(Plan::compile(RecurrenceRule::parse($rule), $startWall));
        $times = [];

        foreach ($walker->walls($walker->near($startWall, $fromWall), $startWall, Moment::parse($until)->wall, new Budget(steps: 10_000_000, occurrences: 1)) as $wall) {
            if ($wall >= $fromWall) {
                $times[] = Moment::local($wall, TimeZone::floating())->format();
            }

            if (count($times) === 40) {
                break;
            }
        }

        return $times;
    }
}
