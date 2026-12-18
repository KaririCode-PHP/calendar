<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Exception;

use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\CalendarCode;
use KaririCode\Calendar\Exception\CalendarConfigurationException;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidValueException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Exception\ErrorCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CalendarCode::class)]
#[CoversClass(ExpansionLimitException::class)]
#[CoversClass(CalendarConfigurationException::class)]
final class ExceptionTest extends TestCase
{
    #[Test]
    public function theCodesAreTheCalBlock(): void
    {
        self::assertSame('CAL', CalendarCode::prefix());
        self::assertSame([4900, 4999], [CalendarCode::block()->first, CalendarCode::block()->last]);
        self::assertInstanceOf(ErrorCode::class, CalendarCode::InvalidRule);
        self::assertCount(count(CalendarCode::cases()), array_unique(array_map(static fn(CalendarCode $code): int => $code->value, CalendarCode::cases())));
        self::assertSame(['TENTATIVE', 'CONFIRMED', 'CANCELLED'], array_map(static fn(EventStatus $status): string => $status->value, EventStatus::cases()));
        self::assertSame(['OPAQUE', 'TRANSPARENT'], array_map(static fn(Transparency $transparency): string => $transparency->value, Transparency::cases()));
    }

    #[Test]
    public function eachCodeHasOneFinalClassAndTheNamesOf1xStillCatchTheirBlocks(): void
    {
        $classes = [];

        foreach (NamedConstructorsTest::namedConstructors() as [$build]) {
            $failure = $build();
            $code = $failure->errorCode;
            self::assertInstanceOf(CalendarCode::class, $code);
            $classes[$code->value][$failure::class] = $failure;
        }

        ksort($classes);
        self::assertSame(array_map(static fn(CalendarCode $code): int => $code->value, CalendarCode::cases()), array_keys($classes), 'every code is thrown');

        foreach ($classes as $code => $failures) {
            self::assertCount(1, $failures, $code . ' has one class (ADR-007)');
            $failure = array_values($failures)[0];
            $class = new ReflectionClass($failure);

            self::assertTrue($class->isFinal(), $class->getShortName());
            self::assertSame($code < 4920, $failure instanceof StreamRejectedException, $class->getShortName() . ': the stream block');
            self::assertSame($code >= 4920 && $code < 4980 && $code !== 4921, $failure instanceof InvalidValueException, $class->getShortName() . ': a value out of its rules');
            self::assertSame(in_array($code, [4921, 4980], true), $failure instanceof ExpansionLimitException || $failure instanceof CalendarConfigurationException, $class->getShortName() . ': a budget or a setting');
        }

    }
}
