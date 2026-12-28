<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Configuration;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Exception\CalendarConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarLimits::class)]
final class CalendarLimitsTest extends TestCase
{
    #[Test]
    public function theDefaultsHoldABusyCalendar(): void
    {
        $limits = new CalendarLimits();

        self::assertSame([4_194_304, 262_144, 20_000, 8, 10_000, 2_000_000], [$limits->maxBytes, $limits->maxLineBytes, $limits->maxComponents, $limits->maxDepth, $limits->maxOccurrences, $limits->maxSteps]);
    }

    #[Test]
    public function everyLimitRunsFromOneToItsCeiling(): void
    {
        $lowest = new CalendarLimits(maxBytes: 1, maxLineBytes: 1, maxComponents: 1, maxDepth: 1, maxOccurrences: 1, maxSteps: 1);
        $highest = new CalendarLimits(maxBytes: 268_435_456, maxLineBytes: 16_777_216, maxComponents: 1_000_000, maxDepth: 64, maxOccurrences: 10_000_000, maxSteps: 1_000_000_000);

        self::assertSame(1, $lowest->maxSteps);
        self::assertSame(64, $highest->maxDepth);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outOfRange')]
    public function aLimitOutOfItsRangeIsRefused(string $setting, int $value, string $range): void
    {
        $this->expectException(CalendarConfigurationException::class);
        $this->expectExceptionMessage('[CAL_4980] The setting "' . $setting . '" runs from 1 to ' . $range . '.');

        new CalendarLimits(...[$setting => $value]);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function outOfRange(): iterable
    {
        yield 'no bytes' => ['maxBytes', 0, '268435456'];
        yield 'too many bytes' => ['maxBytes', 268_435_457, '268435456'];
        yield 'no line' => ['maxLineBytes', 0, '16777216'];
        yield 'too long a line' => ['maxLineBytes', 16_777_217, '16777216'];
        yield 'no component' => ['maxComponents', 0, '1000000'];
        yield 'too many components' => ['maxComponents', 1_000_001, '1000000'];
        yield 'no depth' => ['maxDepth', 0, '64'];
        yield 'too deep' => ['maxDepth', 65, '64'];
        yield 'no occurrence' => ['maxOccurrences', -1, '10000000'];
        yield 'too many occurrences' => ['maxOccurrences', 10_000_001, '10000000'];
        yield 'no step' => ['maxSteps', 0, '1000000000'];
        yield 'too many steps' => ['maxSteps', 1_000_000_001, '1000000000'];
    }
}
