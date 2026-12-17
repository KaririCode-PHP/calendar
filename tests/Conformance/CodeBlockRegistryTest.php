<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Conformance;

use KaririCode\Calendar\Exception\CalendarCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CalendarCode against the ecosystem registry of record, CODE-BLOCKS.md
 * of kariricode/exception, read from the installed package (ADR-006).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function calendarCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(CalendarCode::class);

        self::assertSame('CAL', $table->prefix);
        self::assertSame([4900, 4999], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/calendar |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/calendar');
        self::assertMatchesRegularExpression('/\A\| 4900–4999 \| CAL \| kariricode\/calendar \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'an iCalendar stream the reader cannot read' => [4900, 4919],
            'a recurrence rule and its expansion' => [4920, 4939],
            'an event, a period or a time zone' => [4940, 4959],
            'free/busy and scheduling' => [4960, 4979],
            'a setting of the package' => [4980, 4999],
        ];

        foreach (CalendarCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }

        self::assertCount(21, CalendarCode::cases());
    }
}
