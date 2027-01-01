<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core\Ics;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\EventWriter;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Core\Ics\IcsWriter;
use KaririCode\Calendar\Core\Ics\Text;
use KaririCode\Calendar\Core\Ics\WrittenZones;
use KaririCode\Calendar\Core\Ics\ZoneWriter;
use KaririCode\Calendar\Core\SystemClock;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Frequency;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\LineTooLongException;
use KaririCode\Calendar\Exception\StreamTooLargeException;
use KaririCode\Calendar\Tests\Support\FixedClock;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\RecurrenceRule;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(IcsWriter::class)]
#[CoversClass(EventWriter::class)]
#[CoversClass(ZoneWriter::class)]
#[CoversClass(WrittenZones::class)]
#[CoversClass(Text::class)]
#[CoversClass(SystemClock::class)]
final class IcsWriterTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../../Fixture/Ics/';

    #[Test]
    public function aCalendarIsWrittenAsRfc5545LaysItOut(): void
    {
        $sao = TimeZone::named('America/Sao_Paulo');
        $calendar = new Calendar(events: [
            new Event(
                uid: 'standup@example.com',
                start: Moment::parse('20261221T090000', $sao),
                duration: Duration::parse('PT15M'),
                summary: 'Standup, daily',
                description: "Line one\nLine two; with \\ and ,",
                location: 'Sala 2',
                status: EventStatus::Confirmed,
                sequence: 3,
                rule: RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO,WE,FR;UNTIL=20270131T090000'),
                exclusions: [Moment::parse('20261225T090000', $sao), Moment::parse('20261228T090000', $sao), Moment::parse('20261230')],
                stamp: new DateTimeImmutable('2026-12-01T12:00:00-03:00'),
            ),
            new Event(
                uid: 'holiday@example.com',
                start: Moment::parse('20261224'),
                end: Moment::parse('20261226'),
                summary: 'Christmas',
                transparency: Transparency::Transparent,
                additions: [Moment::parse('20271224')],
            ),
            new Event(uid: 'call@example.com', start: Moment::parse('20261222T130000Z'), end: Moment::parse('20261222T140000Z'), recurrenceId: Moment::parse('20261222T120000Z')),
        ]);

        self::assertSame(Ics::lines(
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//KaririCode//Calendar 1.0//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VTIMEZONE',
            'TZID:America/Sao_Paulo',
            'BEGIN:STANDARD',
            'DTSTART:20260101T000000',
            'TZOFFSETFROM:-0300',
            'TZOFFSETTO:-0300',
            'END:STANDARD',
            'END:VTIMEZONE',
            'BEGIN:VEVENT',
            'UID:standup@example.com',
            'DTSTAMP:20261201T150000Z',
            'DTSTART;TZID=America/Sao_Paulo:20261221T090000',
            'DURATION:PT15M',
            'RRULE:FREQ=WEEKLY;UNTIL=20270131T120000Z;BYDAY=MO,WE,FR',
            'EXDATE;TZID=America/Sao_Paulo:20261225T090000,20261228T090000',
            'EXDATE;VALUE=DATE:20261230',
            'SUMMARY:Standup\, daily',
            'DESCRIPTION:Line one\nLine two\; with \\\\ and \,',
            'LOCATION:Sala 2',
            'STATUS:CONFIRMED',
            'SEQUENCE:3',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:holiday@example.com',
            'DTSTAMP:20261217T100000Z',
            'DTSTART;VALUE=DATE:20261224',
            'DTEND;VALUE=DATE:20261226',
            'RDATE;VALUE=DATE:20271224',
            'SUMMARY:Christmas',
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:call@example.com',
            'DTSTAMP:20261217T100000Z',
            'DTSTART:20261222T130000Z',
            'DTEND:20261222T140000Z',
            'RECURRENCE-ID:20261222T120000Z',
            'END:VEVENT',
            'END:VCALENDAR',
        ), (new IcsWriter(new FixedClock()))->write($calendar));
    }

    #[Test]
    public function aZoneWithDaylightTimeIsWrittenWithItsTransitionsForTenYears(): void
    {
        $lines = ZoneWriter::lines(TimeZone::named('America/New_York')->id, TimeZone::named('America/New_York'), 2026, 2026);

        self::assertSame(['BEGIN:VTIMEZONE', 'TZID:America/New_York', 'BEGIN:DAYLIGHT', 'DTSTART:20260308T020000'], array_slice($lines, 0, 4));
        self::assertStringStartsWith('RDATE:20270314T020000,20280312T020000,', $lines[4]);
        self::assertStringEndsWith(',20360309T020000', $lines[4], 'up to ten years after the last use');
        self::assertSame(['TZOFFSETFROM:-0500', 'TZOFFSETTO:-0400', 'END:DAYLIGHT', 'BEGIN:STANDARD', 'DTSTART:20261101T020000'], array_slice($lines, 5, 5));
        self::assertSame(['TZOFFSETFROM:-0400', 'TZOFFSETTO:-0500', 'END:STANDARD', 'END:VTIMEZONE'], array_slice($lines, -4));
        self::assertSame(['BEGIN:VTIMEZONE', 'TZID:UTC+05:30:15', 'BEGIN:STANDARD', 'DTSTART:20260101T000000', 'TZOFFSETFROM:+053015', 'TZOFFSETTO:+053015', 'END:STANDARD', 'END:VTIMEZONE'], ZoneWriter::lines(TimeZone::fixed(19815)->id, TimeZone::fixed(19815), 2026, 2027));
        self::assertSame('TZOFFSETFROM:-0230', ZoneWriter::lines(TimeZone::fixed(-9000)->id, TimeZone::fixed(-9000), 9999, 9999)[4], 'the last year of the calendar');
        self::assertSame(['DTSTART:20260329T010000', 'TZOFFSETFROM:+0000', 'TZOFFSETTO:+0100'], [ZoneWriter::lines(TimeZone::named('Europe/London')->id, TimeZone::named('Europe/London'), 2026, 2026)[3], ...array_slice(ZoneWriter::lines(TimeZone::named('Europe/London')->id, TimeZone::named('Europe/London'), 2026, 2026), 5, 2)], 'UTC itself is +0000, never -0000');
    }

    #[Test]
    public function aZoneIsWrittenUpToTheLastSecondOfItsLastYear(): void
    {
        $at = static fn(int $year, int $month, int $day, int $seconds): int => (int) gmmktime(0, 0, $seconds, $month, $day, $year);
        $edge = TimeZone::defined('Edge', 0, [[$at(2036, 12, 31, 43200), 3600], [$at(2037, 1, 1, 3600), 0]]);
        $far = TimeZone::defined('Far', 0, [[$at(9999, 6, 1, 0), 3600], [$at(9999, 6, 1, 0) + 366 * 86400, 0]]);

        self::assertSame(['BEGIN:VTIMEZONE', 'TZID:Edge', 'BEGIN:DAYLIGHT', 'DTSTART:20361231T120000', 'TZOFFSETFROM:+0000', 'TZOFFSETTO:+0100', 'END:DAYLIGHT', 'END:VTIMEZONE'], ZoneWriter::lines($edge->id, $edge, 2026, 2026), 'the 31st of December of the tenth year, not the 1st of January after');
        self::assertSame(['BEGIN:VTIMEZONE', 'TZID:Far', 'BEGIN:DAYLIGHT', 'DTSTART:99990601T000000', 'TZOFFSETFROM:+0000', 'TZOFFSETTO:+0100', 'END:DAYLIGHT', 'END:VTIMEZONE'], ZoneWriter::lines($far->id, $far, 9995, 9995), 'and never past 9999');
    }

    #[Test]
    public function eachZoneIsWrittenOnceForEveryYearItsMomentsTouch(): void
    {
        [$york, $chicago, $sao] = [TimeZone::named('America/New_York'), TimeZone::named('America/Chicago'), TimeZone::named('America/Sao_Paulo')];
        $calendar = new Calendar(events: [
            new Event(uid: 'york', start: Moment::parse('20261221T090000', $york), additions: [Moment::parse('20400110T090000', $york)], exclusions: [Moment::parse('20300110T090000', $york)]),
            new Event(uid: 'chicago', start: Moment::parse('20400110T090000', $chicago), additions: [Moment::parse('20261221T090000', $chicago)], exclusions: [Moment::parse('20300110T090000', $chicago)]),
            new Event(uid: 'utc', start: Moment::parse('20261221T090000Z'), additions: [Moment::parse('20261222T090000', $sao)]),
        ]);
        $written = str_replace("\r\n ", '', (new IcsWriter(new FixedClock()))->write($calendar));

        foreach (['America/New_York', 'America/Chicago'] as $id) {
            self::assertMatchesRegularExpression('#TZID:' . $id . '\r\nBEGIN:DAYLIGHT\r\nDTSTART:20260308T020000\r\nRDATE:[0-9T,]*,20500313T020000\r\n#', $written, $id . ' from the first year of its moments to ten years after the last, whatever their order');
        }

        self::assertStringContainsString("TZID:America/Sao_Paulo\r\nBEGIN:STANDARD\r\nDTSTART:20260101T000000\r\nTZOFFSETFROM:-0300\r\n", $written, 'a zone named only by an RDATE');
        self::assertSame(3, substr_count($written, 'BEGIN:VTIMEZONE'));
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function whatTheWriterEmitsTheReaderReadsBackToTheSameOccurrences(string $fixture): void
    {
        $reader = new IcsReader();
        $calendar = $reader->read((string) file_get_contents(self::FIXTURES . $fixture));
        $written = (new IcsWriter(new FixedClock()))->write($calendar);
        $again = $reader->read($written);
        $window = Ics::window('2024-01-01', '2028-01-01');
        $describe = static fn(Calendar $calendar): array => array_map(
            static fn(Occurrence $occurrence): string => $occurrence->event->uid . ' ' . $occurrence->start->format(DATE_ATOM) . ' ' . $occurrence->end->format(DATE_ATOM) . ' ' . $occurrence->event->summary . ' ' . $occurrence->recurrenceId?->format(),
            (new Expander())->occurrences($calendar, $window),
        );

        self::assertSame($describe($calendar), $describe($again));
        self::assertSame($written, (new IcsWriter(new FixedClock()))->write($again), 'a second round changes nothing');

        foreach (explode("\r\n", rtrim($written, "\r\n")) as $line) {
            self::assertLessThanOrEqual(75, strlen($line));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtures(): iterable
    {
        foreach (['google.ics', 'outlook.ics', 'apple.ics', 'defined.ics'] as $fixture) {
            yield $fixture => [$fixture];
        }
    }

    #[Test]
    public function longLinesFoldAt75OctetsWithoutSplittingACharacter(): void
    {
        $summary = str_repeat('ação ', 40);
        $written = (new IcsWriter(new FixedClock()))->write(new Calendar(events: [new Event(uid: 'a', start: Moment::parse('20261221T090000Z'), summary: $summary)]));
        $lines = explode("\r\n", $written);

        foreach ($lines as $line) {
            self::assertLessThanOrEqual(75, strlen($line));
            self::assertTrue(mb_check_encoding($line, 'UTF-8'));
        }

        self::assertSame($summary, (new IcsReader())->read($written)->events[0]->summary);
        self::assertSame('SUMMARY:x', Text::fold('SUMMARY:x'));
        self::assertSame(str_repeat('a', 75) . "\r\n " . str_repeat('a', 74) . "\r\n a", Text::fold(str_repeat('a', 150)));
        self::assertSame(str_repeat('a', 74) . "\r\n é", Text::fold(str_repeat('a', 74) . 'é'), 'a character of two octets moves to the next line');
        self::assertSame(str_repeat('a', 75), Text::fold(str_repeat('a', 75)), 'a line of 75 octets stays whole');
        self::assertSame(str_repeat('a', 75) . "\r\n " . str_repeat('b', 74), Text::fold(str_repeat('a', 75) . str_repeat('b', 74)));
        self::assertSame(str_repeat('a', 73) . "\r\n 😀b", Text::fold(str_repeat('a', 73) . '😀b'), 'and one of four octets');
    }

    #[Test]
    public function textAndParametersAreEscapedAsTheRfcsAsk(): void
    {
        self::assertSame('a\\\\b\\;c\\,d\\ne\\nf\\ng', Text::escape("a\\b;c,d\ne\r\nf\rg"));
        self::assertSame("tab\tkept", Text::escape("tab\tkept\x01\x7F"));
        self::assertSame('America/Sao_Paulo', Text::parameter('America/Sao_Paulo'));
        self::assertSame('"UTC+03:00"', Text::parameter('UTC+03:00'));
        self::assertSame('"a;b"', Text::parameter('a;b'));
        self::assertSame('"a,b"', Text::parameter('a,b'));
        self::assertSame("^'quoted^' ^^ ^n", Text::parameter("\"quoted\" ^ \n\x01"));
        self::assertSame('a^nb^nc', Text::parameter("a\r\nb\rc"), 'CRLF and CR are each a line break');
    }

    #[Test]
    public function aZoneWithAColonInItsIdIsQuotedAndReadBack(): void
    {
        $event = new Event(uid: 'a', start: Moment::of(new DateTimeImmutable('2026-12-21T09:00:00+03:00')), rule: RecurrenceRule::parse('FREQ=DAILY;COUNT=2'));
        $written = (new IcsWriter(new FixedClock()))->write(new Calendar(events: [$event]));

        self::assertStringContainsString('DTSTART;TZID="UTC+03:00":20261221T090000', $written);
        $read = (new IcsReader())->read($written)->events[0];
        self::assertSame('UTC+03:00', $read->start->zone->id);
        self::assertSame($event->start->timestamp(), $read->start->timestamp());
    }

    #[Test]
    public function theSystemClockStampsEventsWithoutAStampInUtc(): void
    {
        $before = time();
        $written = (new IcsWriter())->write(new Calendar(events: [new Event(uid: 'a', start: Moment::parse('20261221T090000Z'))]));
        $stamp = (new IcsReader())->read($written)->events[0]->stamp;

        self::assertNotNull($stamp);
        self::assertGreaterThanOrEqual($before, $stamp->getTimestamp());
        self::assertLessThanOrEqual(time(), $stamp->getTimestamp());
        self::assertSame('UTC', (new SystemClock())->now()->getTimezone()->getName());
    }

    #[Test]
    public function floatingEventsNeedNoVtimezone(): void
    {
        $written = (new IcsWriter(new FixedClock()))->write(new Calendar(events: [
            new Event(uid: 'a', start: Moment::parse('20261221T090000'), end: Moment::parse('20261221T100000'), rule: RecurrenceRule::parse('FREQ=DAILY;UNTIL=20261231T090000')),
        ]));

        self::assertStringNotContainsString('VTIMEZONE', $written);
        self::assertStringContainsString("DTSTART:20261221T090000\r\nDTEND:20261221T100000\r\nRRULE:FREQ=DAILY;UNTIL=20261231T090000\r\n", $written);
    }

    /** Each file of Outlook can have a "Customized Time Zone" of its own. */
    #[Test]
    public function twoZonesWithOneIdAreWrittenWithANameEach(): void
    {
        $zone = static fn(int $hours, string $id = 'Customized Time Zone'): TimeZone => TimeZone::defined($id, 0, [[0, $hours * 3600]]);
        $event = static fn(string $uid, TimeZone $zone): Event => new Event(uid: $uid, start: Moment::parse('20261221T090000', $zone), end: Moment::parse('20261221T100000', $zone), exclusions: [Moment::parse('20261222T090000', $zone)]);
        $calendar = new Calendar([$event('one', $zone(1)), $event('two', $zone(5)), $event('again', $zone(1)), $event('taken', $zone(2, 'Customized Time Zone (2)')), $event('three', $zone(-3)), $event('sao', TimeZone::named('America/Sao_Paulo'))]);
        $text = (new IcsWriter(new FixedClock()))->write($calendar);

        preg_match_all('/^TZID:(.*)\r$/m', $text, $names);
        self::assertSame(['Customized Time Zone', 'Customized Time Zone (3)', 'Customized Time Zone (4)', 'Customized Time Zone (2)', 'America/Sao_Paulo'], $names[1]);

        $read = (new IcsReader())->read($text);
        self::assertSame(
            array_map(static fn(Event $event): array => [$event->uid, $event->start->timestamp(), $event->end?->timestamp(), $event->exclusions[0]->timestamp()], $calendar->events),
            array_map(static fn(Event $event): array => [$event->uid, $event->start->timestamp(), $event->end?->timestamp(), $event->exclusions[0]->timestamp()], $read->events),
            'no event moves',
        );
        preg_match_all('/^TZID:(.*)\r$/m', (new IcsWriter(new FixedClock()))->write($read), $again);
        self::assertEqualsCanonicalizing($names[1], $again[1], 'and the names stay');
    }

    /** @return iterable<string, array{string, string, int}> the rule, the last observance, and the years of the daylight time */
    public static function rulesOnADefinedZone(): iterable
    {
        yield 'no end' => ['FREQ=MONTHLY', '20990329T010000', 73];
        yield 'COUNT, whose end is not known' => ['FREQ=MONTHLY;COUNT=600', '20990329T010000', 73];
        yield 'UNTIL: its year, and ten more' => ['FREQ=MONTHLY;UNTIL=20600101T000000', '20700330T010000', 44];
    }

    /** PHP has no such zone: what the file does not say, no reader knows. */
    #[Test]
    #[DataProvider('rulesOnADefinedZone')]
    public function aRuleOnAZoneThatOnlyAFileDefinesKeepsItsTimes(string $rule, string $last, int $years): void
    {
        $transitions = [];

        for ($year = 2026; $year < 2100; ++$year) {
            foreach (['March' => 3600, 'October' => 0] as $month => $offset) {
                $transitions[] = [(new DateTimeImmutable("last sunday of {$month} {$year} 01:00 UTC"))->getTimestamp(), $offset];
            }
        }

        $zone = TimeZone::defined('GMT Standard Time', 0, $transitions);
        $calendar = new Calendar([new Event(uid: 'rent', start: Moment::parse('20270615T090000', $zone), rule: RecurrenceRule::parse($rule))]);
        $text = (new IcsWriter(new FixedClock()))->write($calendar);
        $unfolded = str_replace("\r\n ", '', $text);

        preg_match('/BEGIN:DAYLIGHT\r\nDTSTART:\d+T010000\r\nRDATE:([0-9T,]+)\r\n/', $unfolded, $dates);
        $dates = $dates[1] ?? '';
        self::assertSame([$last, $years - 1], [substr($dates, -15), substr_count($dates, ',') + 1]);

        foreach (['2045-07-01', '2059-07-01'] as $month) {
            $window = Ics::window($month, substr($month, 0, 8) . '30');
            $times = static fn(Calendar $calendar): array => array_map(static fn(Occurrence $occurrence): int => $occurrence->start->getTimestamp(), (new Expander())->occurrences($calendar, $window));
            self::assertCount(1, $times($calendar));
            self::assertSame($times($calendar), $times((new IcsReader())->read($text)), $month);
        }
    }

    #[Test]
    public function manyDatesOfAZoneAreWrittenInSeveralLines(): void
    {
        $zone = TimeZone::defined('Odd', 0, array_map(static fn(int $day): array => [$day * 86_400, $day % 2 * 3600], range(20_500, 24_499)));
        $lines = ZoneWriter::lines('Odd', $zone, 2026, 9999);
        $dates = array_values(array_map(static fn(string $line): int => substr_count($line, ',') + 1, array_filter($lines, static fn(string $line): bool => str_starts_with($line, 'RDATE:'))));

        self::assertSame([1000, 999, 1000, 998], $dates, 'DTSTART holds the first of each');
    }

    /** RFC 5545 §3.3.10: UNTIL has the type of DTSTART. The UTC date of its time is the next day west of UTC. */
    #[Test]
    public function theUntilOfAnAllDayEventIsWrittenAsADate(): void
    {
        $until = Moment::of(new DateTimeImmutable('2026-12-23 22:30', new DateTimeZone('America/Sao_Paulo')));
        $calendar = new Calendar([new Event(uid: 'fair', start: Moment::parse('20261221'), rule: new RecurrenceRule(Frequency::Daily, until: $until))]);
        $text = (new IcsWriter(new FixedClock()))->write($calendar);
        $days = static fn(Calendar $calendar): int => count((new Expander())->occurrences($calendar, Ics::window('2026-12-01', '2027-01-31')));

        self::assertStringContainsString("\r\nRRULE:FREQ=DAILY;UNTIL=20261223\r\n", $text);
        self::assertSame([3, 3], [$days($calendar), $days((new IcsReader())->read($text))]);
        self::assertSame('FREQ=DAILY;UNTIL=20261224T013000Z', $calendar->events[0]->rule?->format(TimeZone::named('America/Sao_Paulo')), 'UTC when DTSTART has a time');
    }

    #[Test]
    #[Group('fail-closed')]
    public function theWriterStopsAtTheLimitsThatItIsGiven(): void
    {
        $event = new Event(uid: '1', start: Moment::parse('20261221T090000Z'), description: str_repeat('x', 300));
        $calendar = new Calendar([$event]);
        $text = (new IcsWriter(new FixedClock()))->write($calendar);
        $write = static fn(CalendarLimits $limits): string => (new IcsWriter(new FixedClock(), $limits))->write($calendar);

        self::assertSame($text, $write(new CalendarLimits(maxBytes: strlen($text), maxLineBytes: 312)));
        self::assertSame($text, (new IcsReader(new CalendarLimits(maxBytes: strlen($text), maxLineBytes: 312)))->read($text)->events === [] ? '' : $text, 'a reader with the same limits takes it');

        try {
            $write(new CalendarLimits(maxBytes: strlen($text) - 1));
            self::fail('one byte too many');
        } catch (StreamTooLargeException $refused) {
            self::assertSame(strlen($text) - 1, $refused->limit);
        }

        try {
            $write(new CalendarLimits(maxLineBytes: 311));
            self::fail('a line too long');
        } catch (LineTooLongException $refused) {
            self::assertSame([9, 311], [$refused->contentLine, $refused->limit]);
            self::assertStringStartsWith('DESCRIPTION:', explode("\r\n", $text)[8]);
        }
    }
}
