<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Core\Ics;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\Component;
use KaririCode\Calendar\Core\Ics\ComponentParser;
use KaririCode\Calendar\Core\Ics\ContentLine;
use KaririCode\Calendar\Core\Ics\EventReader;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Core\Ics\LineReader;
use KaririCode\Calendar\Core\Ics\Values;
use KaririCode\Calendar\Core\Ics\ZoneReader;
use KaririCode\Calendar\Core\Ics\Zones;
use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\CalendarException;
use KaririCode\Calendar\Exception\DuplicatePropertyException;
use KaririCode\Calendar\Exception\EmptyStreamException;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidEncodingException;
use KaririCode\Calendar\Exception\InvalidEventException;
use KaririCode\Calendar\Exception\InvalidPropertyValueException;
use KaririCode\Calendar\Exception\InvalidRuleException;
use KaririCode\Calendar\Exception\LineTooLongException;
use KaririCode\Calendar\Exception\MalformedLineException;
use KaririCode\Calendar\Exception\MissingPropertyException;
use KaririCode\Calendar\Exception\NestingTooDeepException;
use KaririCode\Calendar\Exception\NotACalendarException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\Exception\StreamTooLargeException;
use KaririCode\Calendar\Exception\TooManyComponentsException;
use KaririCode\Calendar\Exception\UnbalancedComponentException;
use KaririCode\Calendar\Exception\UnknownTimeZoneException;
use KaririCode\Calendar\Exception\UnsupportedFeatureException;
use KaririCode\Calendar\Exception\UnsupportedVersionException;
use KaririCode\Calendar\Tests\Support\Ics;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\TimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(IcsReader::class)]
#[CoversClass(LineReader::class)]
#[CoversClass(ContentLine::class)]
#[CoversClass(ComponentParser::class)]
#[CoversClass(Component::class)]
#[CoversClass(Values::class)]
#[CoversClass(Zones::class)]
#[CoversClass(ZoneReader::class)]
#[CoversClass(EventReader::class)]
final class IcsReaderTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../../Fixture/Ics/';

    #[Test]
    public function unfoldedLinesPreservePhysicalStartAndExactByteLimit(): void
    {
        $reader = new LineReader(new CalendarLimits(maxLineBytes: 6));

        self::assertSame([2 => 'aéxyz', 6 => 'b'], iterator_to_array($reader->lines("\u{FEFF}\r\naé\n x\r\tyz\n\nb")));
        self::assertSame([1 => 'a', 2 => 'b'], iterator_to_array($reader->lines("a\rb\r\n")));
    }

    #[Test]
    public function foldedFirstNonblankLineReportsItsPhysicalNumber(): void
    {
        $reader = new LineReader(new CalendarLimits());

        $this->expectException(MalformedLineException::class);
        $this->expectExceptionMessage('[CAL_4903] Content line 3 is malformed: the stream starts with a folded line.');
        $reader->lines("\r\n\n\tfirst")->current();
    }

    #[Test]
    public function foldedOverflowReportsTheOriginalLine(): void
    {
        $reader = new LineReader(new CalendarLimits(maxLineBytes: 3));

        $this->expectException(LineTooLongException::class);
        $this->expectExceptionMessage('[CAL_4904] Content line 2 is longer than 3 bytes once unfolded.');
        $reader->lines("\nabc\r\n d")->current();
    }

    #[Test]
    public function aGoogleCalendarExportIsRead(): void
    {
        $calendar = self::read('google.ics');
        [$standup, $late, $holiday, $review] = $calendar->events;

        self::assertSame('-//Google Inc//Google Calendar 70.9054//EN', $calendar->productId);
        self::assertSame('standup-7f3a@google.com', $standup->uid);
        self::assertSame('America/Sao_Paulo', $standup->start->zone->id);
        self::assertSame('FREQ=WEEKLY;BYDAY=MO,WE,FR', $standup->rule?->format());
        self::assertSame(["Daily standup\nJoin: https://meet.example.com/xyz", '', EventStatus::Confirmed, Transparency::Opaque], [$standup->description, $standup->location, $standup->status, $standup->transparency]);
        self::assertSame('20261225T090000', $standup->exclusions[0]->format());
        self::assertSame('2026-12-17T12:00:00+00:00', $standup->stamp?->format(DATE_ATOM));
        self::assertSame(['Standup (late)', 1, '20261230T090000'], [$late->summary, $late->sequence, $late->recurrenceId?->format()]);
        self::assertTrue($holiday->isAllDay());
        self::assertSame(Transparency::Transparent, $holiday->transparency);
        self::assertSame(['Review, Q4', 'Sala 2; andar 3', true], [$review->summary, $review->location, $review->start->zone->isUtc()]);
        self::assertNull($review->status);

        $week = array_map(
            static fn(Occurrence $occurrence): string => $occurrence->start->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('D d H:i') . ' ' . $occurrence->event->summary,
            (new Expander())->occurrences($calendar, Ics::window('2026-12-21', '2027-01-02', 'America/Sao_Paulo'), TimeZone::named('America/Sao_Paulo')),
        );
        self::assertSame(['Mon 21 09:00 Standup', 'Tue 22 10:00 Review, Q4', 'Wed 23 09:00 Standup', 'Thu 24 00:00 Christmas break', 'Mon 28 09:00 Standup', 'Wed 30 10:00 Standup (late)', 'Fri 01 09:00 Standup'], $week);
    }

    #[Test]
    public function anOutlookInviteIsReadOnTheZoneItsVtimezoneDefines(): void
    {
        $calendar = self::read('outlook.ics');
        $event = $calendar->events[0];

        self::assertSame('Eastern Standard Time', $event->start->zone->id);
        self::assertSame(112, strlen($event->uid), 'unfolded');
        self::assertSame("Weekly sync of team A.\n", $event->description);
        self::assertSame(-18000, $event->start->zone->offsetAt(1798000000), 'December 2026: EST');
        self::assertSame(-14400, $event->start->zone->offsetAt(1813000000), 'June 2027: EDT');
        $starts = array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format('Y-m-d H:i P'), (new Expander())->occurrences($calendar, Ics::window('2027-03-01', '2027-05-01')));
        self::assertSame(['2027-03-01 09:00 -05:00', '2027-03-08 09:00 -05:00', '2027-03-15 09:00 -04:00', '2027-03-22 09:00 -04:00', '2027-03-29 09:00 -04:00', '2027-04-05 09:00 -04:00'], $starts);
    }

    #[Test]
    public function anAppleExportIsReadWithItsAdditionsAndAnAllDayYearlyEvent(): void
    {
        $calendar = self::read('apple.ics');
        [$review, $birthday] = $calendar->events;

        self::assertSame('Europe/Lisbon', $review->start->zone->id, 'an IANA name is read on the database, not on VTIMEZONE');
        self::assertSame(['20270415T100000', '20270520T100000'], array_map(static fn($moment): string => $moment->format(), $review->additions));
        self::assertSame("Ana's birthday", $birthday->summary);
        self::assertCount(8, (new Expander())->expand($review, Ics::window('2027-01-01', '2028-01-01')));
        self::assertCount(2, (new Expander())->expand($birthday, Ics::window('2026-01-01', '2028-01-01')));
    }

    #[Test]
    public function aVtimezoneOfItsOwnIsReadFromItsObservances(): void
    {
        $zone = self::read('defined.ics')->events[0]->start->zone;
        $at = static fn(string $utc): int => $zone->offsetAt((new \DateTimeImmutable($utc))->getTimestamp());

        self::assertSame('Fictional/Summer Island', $zone->id);
        self::assertSame(7200, $at('2019-06-01T00:00:00Z'), 'before the first observance: its TZOFFSETFROM');
        self::assertSame(7200, $at('2024-06-07T00:59:59Z'));
        self::assertSame(10800, $at('2024-06-07T01:00:00Z'), 'DTSTART of DAYLIGHT, 03:00 on +02:00');
        self::assertSame(7200, $at('2024-09-08T01:00:00Z'), 'the second Sunday of September, 04:00 on +03:00');
        self::assertSame(10800, $at('2025-06-06T01:00:00Z'), 'an RDATE');
        self::assertSame(10800, $at('2026-06-05T01:00:00Z'));
        self::assertSame(7200, $at('2026-09-13T01:00:00Z'), 'the third of COUNT=3');
        self::assertSame(5400, $at('2027-01-01T00:00:00Z'));
        self::assertSame(5400, $at('2028-12-31T22:00:00Z'), 'UNTIL=2029-01-01 in UTC holds 2028');
        self::assertSame(5400, $at('2035-06-10T00:00:00Z'), 'the last offset holds');
        self::assertSame([[1717722000, 7200, 10800], [1725757200, 10800, 7200]], $zone->transitions(1704067200, 1735689599), 'the transitions of 2024');
    }

    #[Test]
    public function linesMayEndInLfOrCrAndCarryAByteOrderMarkAndBlankLines(): void
    {
        $crlf = Ics::calendar(Ics::event('DTSTART:20261221T090000Z'));

        foreach (["\u{FEFF}" . $crlf, str_replace("\r\n", "\n", $crlf), str_replace("\r\n", "\r", $crlf), str_replace("\r\n", "\r\n\r\n", $crlf)] as $stream) {
            self::assertSame('event@example.com', (new IcsReader())->read($stream)->events[0]->uid);
        }
    }

    #[Test]
    public function parametersAreQuotedCaretEncodedListedAndReadWithoutRegardToCase(): void
    {
        $calendar = (new IcsReader())->read(Ics::calendar(Ics::event(
            'dtstart;tzid="America/Sao_Paulo";X-NOTE=a^\'b^\'^n^^,"c:d";X-EMPTY="":20261221T090000',
            'SUMMARY;X-A=1:Folded and',
            '  joined, with a tab',
            "\t too",
            'EXDATE;VALUE=DATE:20261222,20261223',
            'EXDATE:20261224T090000,20261225T090000',
            'RDATE:20261230T090000',
            'TRANSP:transparent',
            'STATUS:tentative',
        )));
        $event = $calendar->events[0];

        self::assertSame('America/Sao_Paulo', $event->start->zone->id);
        self::assertSame('Folded and joined, with a tab too', $event->summary);
        self::assertSame(['20261222', '20261223', '20261224T090000', '20261225T090000'], array_map(static fn($moment): string => $moment->format(), $event->exclusions));
        self::assertSame(Transparency::Transparent, $event->transparency);
        self::assertSame(EventStatus::Tentative, $event->status);
        self::assertCount(1, (new IcsReader())->read(Ics::calendar(Ics::event('DTSTART;VALUE=DATE:20261221', 'RDATE;VALUE=DATE:20261230')))->events[0]->additions);

        $line = ContentLine::parse('X;TZID=a^\'b^\'^n^^,"c:d";RANGE="";tzid=e;CN=f:value:with:colons', 7);
        self::assertSame(['TZID' => 'a"b"' . "\n" . '^', 'RANGE' => ''], $line->parameters, 'the first value of each parameter that the package reads');
        self::assertSame('value:with:colons', $line->value);
        self::assertSame('a"b"' . "\n^", $line->parameter('TZID'));
        self::assertNull($line->parameter('CN'));
        self::assertSame('c:d', ContentLine::parse('X;VALUE="c:d",e:', 1)->parameter('VALUE'));
        self::assertSame(7, $line->line);
    }

    #[Test]
    public function textUnescapesNewLinesAndTheSeparators(): void
    {
        $event = (new IcsReader())->read(Ics::calendar(Ics::event('DTSTART:20261221T090000Z', 'DESCRIPTION:a\\nb\\Nc\\\\d\\;e\\,f\\:g\\', 'LOCATION:ação')))->events[0];

        self::assertSame("a\nb\nc\\d;e,f:g", $event->description);
        self::assertSame('ação', $event->location);
    }

    #[Test]
    public function otherComponentsAndPropertiesAreLeftAside(): void
    {
        $calendar = (new IcsReader())->read(Ics::calendar(
            'X-WR-CALNAME:Team',
            'BEGIN:VTODO',
            'UID:todo',
            'END:VTODO',
            'BEGIN:X-CUSTOM',
            'BEGIN:VEVENT',
            'UID:nested',
            'END:VEVENT',
            'END:X-CUSTOM',
            Ics::event('DTSTART:20261221T090000Z', 'X-PROP;X-P=1:anything', 'ATTENDEE:mailto:a@example.com'),
        ));

        self::assertCount(1, $calendar->events);
        self::assertSame(Calendar::PRODUCT_ID, (new IcsReader())->read(Ics::lines('BEGIN:VCALENDAR', 'VERSION:2.0', Ics::event('DTSTART:20261221T090000Z'), 'END:VCALENDAR'))->productId, 'PRODID absent');
        self::assertSame([], (new IcsReader())->read(Ics::lines('BEGIN:VCALENDAR', 'VERSION:2.0', 'END:VCALENDAR'))->events);
        self::assertCount(1, (new IcsReader())->read(Ics::calendar('CALSCALE:gregorian', Ics::event('DTSTART:20261221T090000Z')))->events);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTzidOutsideTheDatabaseWithoutVtimezoneIsRefused(): void
    {
        $this->expectException(UnknownTimeZoneException::class);
        $this->expectExceptionMessage('[CAL_4941] The time zone is neither in the IANA database nor defined by the stream.');

        (new IcsReader())->read(Ics::calendar(Ics::event('DTSTART;TZID=Nowhere:20261221T090000')));
    }

    #[Test]
    public function anIanaTzidWithoutVtimezoneIsReadOnTheDatabase(): void
    {
        self::assertSame('Asia/Tokyo', (new IcsReader())->read(Ics::calendar(Ics::event('DTSTART;TZID=Asia/Tokyo:20261221T090000')))->events[0]->start->zone->id);
    }

    /**
     * @param class-string<CalendarException> $error
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('rejected')]
    public function aStreamOutOfTheRulesIsRejected(string $stream, string $error, string $message): void
    {
        $this->expectException($error);
        $this->expectExceptionMessage($message);

        (new IcsReader(new CalendarLimits(maxBytes: 4096, maxLineBytes: 200, maxComponents: 6, maxDepth: 3)))->read($stream);
    }

    /**
     * @return iterable<string, array{string, class-string<CalendarException>, string}>
     */
    public static function rejected(): iterable
    {
        $event = static fn(string ...$lines): string => Ics::calendar(Ics::event(...$lines));

        yield 'empty' => ['', EmptyStreamException::class, '[CAL_4900] The iCalendar stream is empty.'];
        yield 'too large' => [str_repeat('x', 4097), StreamTooLargeException::class, '[CAL_4901] The iCalendar stream is larger than 4096 bytes.'];
        yield 'not UTF-8' => [Ics::calendar(Ics::event('DTSTART:20261221T090000Z', "SUMMARY:\xC3\x28")), InvalidEncodingException::class, '[CAL_4902] The iCalendar stream must be UTF-8 (RFC 5545 §3.1.4).'];
        yield 'a NUL byte' => [Ics::calendar(Ics::event('DTSTART:20261221T090000Z', "SUMMARY:a\0b")), InvalidEncodingException::class, '[CAL_4902] The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).'];
        yield 'a NUL byte in a date' => [$event("DTSTART:20261221\0"), InvalidEncodingException::class, '[CAL_4902] The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).'];
        yield 'a NUL byte in a TZID' => [$event("DTSTART;TZID=Europe/Lisbon\0:20261221T090000"), InvalidEncodingException::class, '[CAL_4902] The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).'];
        yield 'a NUL byte in a rule' => [$event('DTSTART:20261221T090000Z', "RRULE:FREQ=DAILY;UNTIL=20261231\0"), InvalidEncodingException::class, '[CAL_4902] The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).'];
        yield 'blank lines only' => ["\r\n\r\n", NotACalendarException::class, '[CAL_4913] The stream is not one VCALENDAR object: it holds no content line.'];
        yield 'a folded first line' => [" BEGIN:VCALENDAR\r\n", MalformedLineException::class, '[CAL_4903] Content line 1 is malformed: the stream starts with a folded line.'];
        yield 'a line too long' => [Ics::calendar(Ics::event('DTSTART:20261221T090000Z', 'SUMMARY:' . str_repeat('a', 300))), LineTooLongException::class, '[CAL_4904] Content line 8 is longer than 200 bytes once unfolded.'];
        yield 'a folded line too long' => [Ics::calendar(Ics::event('DTSTART:20261221T090000Z', 'SUMMARY:' . str_repeat('a', 70), ...array_fill(0, 3, ' ' . str_repeat('b', 70)))), LineTooLongException::class, '[CAL_4904] Content line 8 is longer than 200 bytes once unfolded.'];
        yield 'no colon' => [Ics::calendar('X-PROP'), MalformedLineException::class, '[CAL_4903] Content line 4 is malformed: ":" was expected at column 7.'];
        yield 'no name' => [Ics::calendar(':value'), MalformedLineException::class, '[CAL_4903] Content line 4 is malformed: a name of letters, digits and "-" was expected at column 1.'];
        yield 'a bad parameter name' => [Ics::calendar('X;=a:b'), MalformedLineException::class, 'a name of letters, digits and "-" was expected at column 3'];
        yield 'a parameter without value' => [Ics::calendar('X;A:b'), MalformedLineException::class, '"=" was expected at column 4'];
        yield 'an unclosed quote' => [Ics::calendar('X;A="abc:def'), MalformedLineException::class, '":" was expected at column 5'];
        yield 'text after a quote' => [Ics::calendar('X;A="a"b:c'), MalformedLineException::class, '":" was expected at column 8'];
        yield 'a control character in a value' => [Ics::calendar("X:a\x01b"), MalformedLineException::class, 'its value holds a control character'];
        yield 'a control character in a parameter' => [Ics::calendar("X;A=a\x01b:c"), MalformedLineException::class, '":" was expected at column 6'];
        yield 'a property outside' => [Ics::lines('VERSION:2.0'), UnbalancedComponentException::class, '[CAL_4905] Line 1: a property lies outside any component.'];
        yield 'a component not closed' => [Ics::lines('BEGIN:VCALENDAR', 'VERSION:2.0'), UnbalancedComponentException::class, '[CAL_4905] Line 1: a component is not closed.'];
        yield 'an END that does not match' => [Ics::lines('BEGIN:VCALENDAR', 'BEGIN:VEVENT', 'END:VCALENDAR'), UnbalancedComponentException::class, '[CAL_4905] Line 3: an END does not close the component that is open.'];
        yield 'a BEGIN without name' => [Ics::lines('BEGIN:VCALENDAR', 'BEGIN:V EVENT', 'END:VCALENDAR'), MalformedLineException::class, '[CAL_4903] Content line 2 is malformed: BEGIN names a component of letters, digits and "-".'];
        yield 'two objects' => [Ics::calendar() . Ics::calendar(), NotACalendarException::class, '[CAL_4913] The stream is not one VCALENDAR object: content follows the END of its first component.'];
        yield 'not a calendar' => [Ics::lines('BEGIN:VEVENT', 'END:VEVENT'), NotACalendarException::class, '[CAL_4913] The stream is not one VCALENDAR object: its first component is another.'];
        yield 'too many components' => [Ics::calendar(...array_fill(0, 6, 'BEGIN:X' . "\r\n" . 'END:X')), TooManyComponentsException::class, '[CAL_4906] The iCalendar stream holds more than 6 components.'];
        yield 'too deep' => [Ics::calendar('BEGIN:A', 'BEGIN:B', 'BEGIN:C', 'END:C', 'END:B', 'END:A'), NestingTooDeepException::class, '[CAL_4907] Line 6: components nest deeper than 3.'];
        yield 'no VERSION' => [Ics::lines('BEGIN:VCALENDAR', 'END:VCALENDAR'), MissingPropertyException::class, '[CAL_4908] "VCALENDAR" must carry "VERSION".'];
        yield 'VERSION 1.0' => [Ics::lines('BEGIN:VCALENDAR', 'VERSION:1.0', 'END:VCALENDAR'), UnsupportedVersionException::class, '[CAL_4911] The calendar has a VERSION other than "2.0"; only RFC 5545 is read.'];
        yield 'two VERSIONs' => [Ics::lines('BEGIN:VCALENDAR', 'VERSION:2.0', 'VERSION:2.0', 'END:VCALENDAR'), DuplicatePropertyException::class, '[CAL_4909] "VCALENDAR" carries "VERSION" more than once.'];
        yield 'another scale' => [Ics::calendar('CALSCALE:HEBREW'), UnsupportedFeatureException::class, '[CAL_4912] The stream uses a CALSCALE other than GREGORIAN, which the package does not read.'];
        yield 'no UID' => [Ics::calendar('BEGIN:VEVENT', 'DTSTART:20261221T090000Z', 'END:VEVENT'), MissingPropertyException::class, '[CAL_4908] "VEVENT" must carry "UID".'];
        yield 'no DTSTART' => [$event(), MissingPropertyException::class, '[CAL_4908] "VEVENT" must carry "DTSTART".'];
        yield 'two DTSTARTs' => [$event('DTSTART:20261221T090000Z', 'DTSTART:20261222T090000Z'), DuplicatePropertyException::class, '[CAL_4909] "VEVENT" carries "DTSTART" more than once.'];
        yield 'two RRULEs' => [$event('DTSTART:20261221T090000Z', 'RRULE:FREQ=DAILY', 'RRULE:FREQ=WEEKLY'), DuplicatePropertyException::class, '"VEVENT" carries "RRULE" more than once'];
        yield 'EXRULE' => [$event('DTSTART:20261221T090000Z', 'EXRULE:FREQ=DAILY'), UnsupportedFeatureException::class, '[CAL_4912] The stream uses EXRULE, which RFC 5545 deprecates and the package does not read.'];
        yield 'RANGE' => [$event('DTSTART:20261221T090000Z', 'RECURRENCE-ID;RANGE=THISANDFUTURE:20261221T090000Z'), UnsupportedFeatureException::class, '[CAL_4912] The stream uses RECURRENCE-ID with RANGE, which the package does not read.'];
        yield 'an RDATE period' => [$event('DTSTART:20261221T090000Z', 'RDATE;VALUE=PERIOD:20261222T090000Z/PT1H'), UnsupportedFeatureException::class, '[CAL_4912] The stream uses "RDATE" values of type PERIOD, which the package does not read.'];
        yield 'another value type' => [$event('DTSTART;VALUE=TEXT:20261221T090000Z'), InvalidPropertyValueException::class, '[CAL_4910] The value of "DTSTART" is not valid: its VALUE parameter is neither DATE nor DATE-TIME.'];
        yield 'a date that does not parse' => [$event('DTSTART:2026-12-21'), InvalidPropertyValueException::class, '[CAL_4910] The value of "DTSTART" is not valid: the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5).'];
        yield 'a time where DATE is asked' => [$event('DTSTART;VALUE=DATE:20261221T090000Z'), InvalidPropertyValueException::class, '[CAL_4910] The value of "DTSTART" is not valid: its VALUE parameter names another type than the text has.'];
        yield 'a date where DATE-TIME is asked' => [$event('DTSTART;VALUE=DATE-TIME:20261221'), InvalidPropertyValueException::class, '[CAL_4910] The value of "DTSTART" is not valid: its VALUE parameter names another type than the text has.'];
        yield 'two values for DTSTART' => [$event('DTSTART:20261221T090000Z,20261222T090000Z'), InvalidPropertyValueException::class, 'one DATE or DATE-TIME was expected'];
        yield 'a bad DURATION' => [$event('DTSTART:20261221T090000Z', 'DURATION:-PT1H'), InvalidPropertyValueException::class, '[CAL_4910] The value of "DURATION" is not valid: a non-negative DURATION was expected.'];
        yield 'a bad STATUS' => [$event('DTSTART:20261221T090000Z', 'STATUS:NEEDS-ACTION'), InvalidPropertyValueException::class, 'a VEVENT is TENTATIVE, CONFIRMED or CANCELLED'];
        yield 'a bad TRANSP' => [$event('DTSTART:20261221T090000Z', 'TRANSP:SOMETIMES'), InvalidPropertyValueException::class, 'OPAQUE or TRANSPARENT was expected'];
        yield 'a bad SEQUENCE' => [$event('DTSTART:20261221T090000Z', 'SEQUENCE:one'), InvalidPropertyValueException::class, '[CAL_4910] The value of "SEQUENCE" is not valid: an integer was expected.'];
        yield 'DTEND with DURATION' => [$event('DTSTART:20261221T090000Z', 'DTEND:20261221T100000Z', 'DURATION:PT1H'), InvalidEventException::class, '[CAL_4942] The event is not valid: DTEND and DURATION exclude each other.'];
        yield 'a bad rule' => [$event('DTSTART:20261221T090000Z', 'RRULE:FREQ=DAILY;COUNT=2;UNTIL=20261231'), InvalidRuleException::class, '[CAL_4920] The recurrence rule is not valid: COUNT and UNTIL exclude each other.'];
        yield 'two masters with one UID' => [Ics::calendar(Ics::event('DTSTART:20261221T090000Z'), Ics::event('DTSTART:20261222T090000Z')), InvalidEventException::class, '[CAL_4942] The event is not valid: two events share a UID.'];
        yield 'a VTIMEZONE without TZID' => [Ics::calendar('BEGIN:VTIMEZONE', 'END:VTIMEZONE'), MissingPropertyException::class, '"VTIMEZONE" must carry "TZID"'];
        yield 'a VTIMEZONE without observances' => [Ics::calendar('BEGIN:VTIMEZONE', 'TZID:Own', 'END:VTIMEZONE', Ics::event('DTSTART;TZID=Own:20261221T090000')), MissingPropertyException::class, '[CAL_4908] "VTIMEZONE" must carry a "STANDARD" or a "DAYLIGHT" component.'];
        yield 'an observance without TZOFFSETTO' => [Ics::calendar('BEGIN:VTIMEZONE', 'TZID:Own', 'BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:+0100', 'END:STANDARD', 'END:VTIMEZONE', Ics::event('DTSTART;TZID=Own:20261221T090000')), MissingPropertyException::class, '"STANDARD" must carry "TZOFFSETTO"'];
        yield 'a bad offset' => [Ics::calendar('BEGIN:VTIMEZONE', 'TZID:Own', 'BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:+2400', 'TZOFFSETTO:+0100', 'END:STANDARD', 'END:VTIMEZONE', Ics::event('DTSTART;TZID=Own:20261221T090000')), InvalidPropertyValueException::class, '[CAL_4910] The value of "TZOFFSETFROM" is not valid: an offset ±HHMM or ±HHMMSS was expected.'];
    }

    #[Test]
    #[Group('fail-closed')]
    public function whatARefusedStreamGaveIsDataNotText(): void
    {
        $reader = new IcsReader();

        try {
            $reader->read(Ics::lines('BEGIN:VCALENDAR', 'VERSION:1.0', 'END:VCALENDAR'));
            self::fail('refused');
        } catch (UnsupportedVersionException $error) {
            self::assertSame('1.0', $error->version);
        }

        try {
            $reader->read(Ics::calendar('CALSCALE:HEBREW'));
            self::fail('refused');
        } catch (UnsupportedFeatureException $error) {
            self::assertSame('HEBREW', $error->scale);
            self::assertStringNotContainsString('HEBREW', $error->getMessage());
        }

        try {
            $reader->read(Ics::lines('BEGIN:VCALENDAR', 'BEGIN:VEVENT', 'END:VCALENDAR'));
            self::fail('refused');
        } catch (UnbalancedComponentException $error) {
            self::assertSame([3, 'VEVENT'], [$error->contentLine, $error->name]);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVtimezoneMayNotSpendMoreStepsThanTheLimit(): void
    {
        $stream = Ics::calendar(
            'BEGIN:VTIMEZONE',
            'TZID:Busy',
            'BEGIN:STANDARD',
            'DTSTART:20200101T000000',
            'TZOFFSETFROM:+0100',
            'TZOFFSETTO:+0100',
            'RRULE:FREQ=SECONDLY',
            'END:STANDARD',
            'END:VTIMEZONE',
            Ics::event('DTSTART;TZID=Busy:20261221T090000'),
        );

        $this->expectException(ExpansionLimitException::class);
        (new IcsReader(new CalendarLimits(maxSteps: 10_000)))->read($stream);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('zonesTooLargeToHold')]
    public function aVtimezoneIsRefusedBeforeItsTransitionsFillTheMemory(string $rule): void
    {
        $stream = Ics::calendar('BEGIN:VTIMEZONE', 'TZID:Busy', 'BEGIN:STANDARD', 'DTSTART:20260101T000000', 'TZOFFSETFROM:+0000', 'TZOFFSETTO:+0100', 'RRULE:' . $rule, 'END:STANDARD', 'END:VTIMEZONE', Ics::event('DTSTART;TZID=Busy:20261221T090000'));
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            (new IcsReader())->read($stream);
            self::fail('refused');
        } catch (ExpansionLimitException) {
            self::assertLessThan(64 * 1_048_576, memory_get_peak_usage() - $before);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function zonesTooLargeToHold(): iterable
    {
        yield 'every second of a year in one period' => [Ics::everySecondOfTheYear()];
        yield 'a second a period, 600 000 of them' => ['FREQ=SECONDLY;COUNT=600000'];
    }

    /** A stream is mostly lines of no use here: attendees, alarms and what each program adds. They are checked, and not held. */
    #[Test]
    public function whatThePackageDoesNotReadIsCheckedAndNotHeld(): void
    {
        $parser = new ComponentParser(new CalendarLimits());
        $read = static fn(string ...$lines): Component => $parser->parse((new LineReader(new CalendarLimits()))->lines(Ics::calendar(...$lines)));
        $root = $read(...['X-WR-CALNAME:Team', 'BEGIN:VEVENT', 'UID:1', 'ATTENDEE;CN=Ana:mailto:ana@example.com', 'BEGIN:VALARM', 'TRIGGER:-PT5M', 'END:VALARM', 'END:VEVENT', 'BEGIN:VTODO', 'UID:2', 'END:VTODO']);

        self::assertSame(['VERSION', 'PRODID'], array_column($root->properties, 'name'));
        self::assertSame(['VEVENT'], array_column($root->components, 'name'));
        self::assertSame(['UID'], array_column($root->components[0]->properties, 'name'));
        self::assertSame([], $root->components[0]->components);

        foreach (['X-BROKEN' => 'a line without a colon', "X:\x01" => 'a control character', 'BEGIN:VALARM' => 'a component without an end'] as $line => $fault) {
            try {
                $read(...['BEGIN:VEVENT', 'UID:1', $line, 'END:VEVENT']);
                self::fail($fault . ' is refused');
            } catch (StreamRejectedException $refused) {
                self::assertContains($refused->getCode(), [4903, 4905], $fault);
            }
        }
    }

    /** A line is joined in place: with a copy for each fold this one would take minutes. */
    #[Test]
    public function aLineOfManyFoldsIsJoinedInOnePass(): void
    {
        $line = 'DESCRIPTION:' . str_repeat("\n x", 200_000);
        $start = hrtime(true);
        $event = (new IcsReader())->read(Ics::calendar('BEGIN:VEVENT', 'UID:1', 'DTSTART:20261221T090000Z', $line, 'END:VEVENT'))->events[0];

        self::assertSame(200_000, strlen($event->description));
        self::assertLessThan(5, (hrtime(true) - $start) / 1e9);
    }

    #[Test]
    public function offsetsWithSecondsAndNegativeOnesAreRead(): void
    {
        $stream = Ics::calendar(
            'BEGIN:VTIMEZONE',
            'TZID:Old',
            'BEGIN:STANDARD',
            'DTSTART:18000101T000000',
            'TZOFFSETFROM:-030628',
            'TZOFFSETTO:-030628',
            'END:STANDARD',
            'END:VTIMEZONE',
            Ics::event('DTSTART;TZID=Old:20261221T090000'),
        );

        self::assertSame(-11188, (new IcsReader())->read($stream)->events[0]->start->zone->offsetAt(0));
    }

    #[Test]
    public function aVtimezoneCountsFromDtstartHoldsUntilToTheSecondAndReadsUtcRdatesOnTheOffsetBefore(): void
    {
        $stream = Ics::calendar(
            'BEGIN:VTIMEZONE',
            'TZID:Test/Rules',
            'BEGIN:STANDARD',
            'DTSTART:18831001T020000',
            'TZOFFSETFROM:+0200',
            'TZOFFSETTO:+0100',
            'RDATE:18841001T020000,18851001T020000,18861001T020000',
            'END:STANDARD',
            'BEGIN:DAYLIGHT',
            'DTSTART:18840401T020000',
            'TZOFFSETFROM:+0100',
            'TZOFFSETTO:+0200',
            'RRULE:FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1;COUNT=3',
            'END:DAYLIGHT',
            'BEGIN:DAYLIGHT',
            'DTSTART:20060402T020000',
            'TZOFFSETFROM:+0100',
            'TZOFFSETTO:+0200',
            'RRULE:FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=2;UNTIL=20070402T010000Z',
            'RDATE:20090402T010000Z',
            'END:DAYLIGHT',
            'BEGIN:STANDARD',
            'DTSTART:20061001T030000',
            'TZOFFSETFROM:+0200',
            'TZOFFSETTO:+0100',
            'RRULE:FREQ=YEARLY;BYMONTH=10;BYMONTHDAY=1',
            'END:STANDARD',
            'END:VTIMEZONE',
            Ics::event('DTSTART;TZID=Test/Rules:20261221T090000'),
        );
        $zone = (new IcsReader())->read($stream)->events[0]->start->zone;
        $at = static fn(string $utc): int => $zone->offsetAt((new \DateTimeImmutable($utc))->getTimestamp());

        self::assertSame(7200, $at('1883-06-01T00:00:00Z'), 'before the first start: the TZOFFSETFROM of the earliest observance');
        self::assertSame(3600, $at('1883-10-01T00:00:00Z'));
        self::assertSame(7200, $at('1885-06-01T00:00:00Z'), 'COUNT counts from DTSTART, before 1900 too');
        self::assertSame(3600, $at('1887-06-01T00:00:00Z'), 'and stops at the third');
        self::assertSame(7200, $at('2007-06-01T00:00:00Z'), 'an instance at UNTIL is the last');
        self::assertSame(3600, $at('2008-06-01T00:00:00Z'));
        self::assertSame([3600, 7200], [$at('2009-04-02T00:59:59Z'), $at('2009-04-02T01:00:00Z')], 'an RDATE in UTC is an instant');
    }

    #[Test]
    public function aVtimezoneIsReadOnceHoweverManyTimesItIsNamed(): void
    {
        $zone = ['BEGIN:VTIMEZONE', 'TZID:Own/Zone', 'BEGIN:DAYLIGHT', 'DTSTART:19700308T020000', 'TZOFFSETFROM:-0500', 'TZOFFSETTO:-0400', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=2SU', 'END:DAYLIGHT', 'BEGIN:STANDARD', 'DTSTART:19701101T020000', 'TZOFFSETFROM:-0400', 'TZOFFSETTO:-0500', 'RRULE:FREQ=YEARLY;BYMONTH=11;BYDAY=1SU', 'END:STANDARD', 'END:VTIMEZONE'];
        $event = static fn(string $uid): string => Ics::lines('BEGIN:VEVENT', 'UID:' . $uid, 'DTSTAMP:20261201T120000Z', 'DTSTART;TZID=Own/Zone:20261221T090000', 'DTEND;TZID=Own/Zone:20261221T100000', 'END:VEVENT');
        $stream = Ics::calendar(...[...$zone, $event('a'), $event('b'), $event('c')]);

        self::assertCount(3, (new IcsReader(new CalendarLimits(maxSteps: 10_540)))->read($stream)->events, 'two observances, 230 years of three steps each and 229 transitions of twenty: the steps of one reading');

        $this->expectException(ExpansionLimitException::class);
        (new IcsReader(new CalendarLimits(maxSteps: 10_539)))->read($stream);
    }

    #[Test]
    public function aCountedObservanceStopsWalkingAtItsCount(): void
    {
        $stream = Ics::calendar('BEGIN:VTIMEZONE', 'TZID:Own/Count', 'BEGIN:DAYLIGHT', 'DTSTART:20070311T020000', 'TZOFFSETFROM:-0500', 'TZOFFSETTO:-0400', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=2SU;COUNT=2', 'END:DAYLIGHT', 'BEGIN:STANDARD', 'DTSTART:20071104T020000', 'TZOFFSETFROM:-0400', 'TZOFFSETTO:-0500', 'RRULE:FREQ=YEARLY;BYMONTH=11;BYDAY=1SU;COUNT=2', 'END:STANDARD', 'END:VTIMEZONE', Ics::event('DTSTART;TZID=Own/Count:20261221T090000'));

        self::assertSame(-18000, (new IcsReader(new CalendarLimits(maxSteps: 56)))->read($stream)->events[0]->start->zone->offsetAt(1798200000), 'three years, two moves and one transition for each observance, not two centuries');
    }

    #[Test]
    public function namesOfComponentsAndValueTypesAreReadWithoutRegardToCase(): void
    {
        $event = (new IcsReader())->read(Ics::lines('begin:vcalendar', 'VERSION:2.0', 'BEGIN:vEvent', 'UID:a', 'DTSTART;VALUE=date:20261221', 'end:vevent', 'End:VCalendar'))->events[0];

        self::assertSame(['a', true, 0], [$event->uid, $event->start->isDate, $event->sequence], 'no SEQUENCE is 0');
    }

    #[Test]
    public function aStreamAtEveryLimitIsRead(): void
    {
        $stream = Ics::calendar(Ics::event('DTSTART:20261221T090000Z', 'SUMMARY:' . str_repeat('a', 70), ' ' . str_repeat('b', 30)));
        $limits = new CalendarLimits(maxBytes: strlen($stream), maxLineBytes: strlen('SUMMARY:') + 100, maxComponents: 2, maxDepth: 2);

        self::assertSame(str_repeat('a', 70) . str_repeat('b', 30), (new IcsReader($limits))->read($stream)->events[0]->summary);
    }

    private static function read(string $fixture): Calendar
    {
        return (new IcsReader())->read((string) file_get_contents(self::FIXTURES . $fixture));
    }

    /** Of two definitions that differ one is wrong, and nobody knows which. */
    #[Test]
    #[Group('fail-closed')]
    public function aTimeZoneDefinedInTwoWaysIsRefused(): void
    {
        $zone = static fn(string $offset, string $id = 'Customized Time Zone'): string => Ics::lines(...['BEGIN:VTIMEZONE', 'TZID:' . $id, 'BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:' . $offset, 'TZOFFSETTO:' . $offset, 'END:STANDARD', 'END:VTIMEZONE']);
        $read = static fn(string $id, string ...$zones): Event => (new IcsReader())->read(Ics::calendar(...[...$zones, Ics::event("DTSTART;TZID={$id}:20261221T090000")]))->events[0];

        self::assertSame('2026-12-21T09:00:00+02:00', $read('Customized Time Zone', $zone('+0200'), $zone('+0200'))->start->dateTime()->format('c'), 'some programs repeat it for each event');
        self::assertSame('-03:00', $read('America/Sao_Paulo', $zone('+0200', 'America/Sao_Paulo'), $zone('+0100', 'America/Sao_Paulo'))->start->dateTime()->format('P'), 'an IANA name is read on the database');
        self::assertSame('+00:00', $read('UTC', $zone('+0200'), $zone('+0100'))->start->dateTime()->format('P'), 'no event names it');

        $this->expectExceptionObject(InvalidPropertyValueException::timeZoneDefinedTwice());

        $read('Customized Time Zone', $zone('+0200'), $zone('+0100'));
    }
}
