# KaririCode Calendar

[![CI](https://github.com/KaririCode-PHP/calendar/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/calendar/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/calendar)](https://packagist.org/packages/kariricode/calendar)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

iCalendar (RFC 5545) for PHP 8.4: events and recurrence rules expanded across time zones, `.ics` reading and writing, free/busy, open slots and scheduling conflicts.

An application that shows a team's week, books a meeting room or imports
an invitation meets the same problems: a rule such as "the last Friday of
each month, except in December", a meeting at 09:00 that must stay at 09:00
when the clocks change, an Outlook invitation whose time zone is called
"Eastern Standard Time", a feed that someone built to keep a parser busy
forever. This package answers them once, by the RFC: rules checked and
walked on the wall clock of their zone, every example of RFC 5545 and 320
random rules verified against python-dateutil, streams read strictly within
limits, and every refusal an exception with its own code.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Events in code](#events-in-code)
- [Time zones](#time-zones)
- [Writing .ics](#writing-ics)
- [Free/busy, slots and conflicts](#freebusy-slots-and-conflicts)
- [Resource limits](#resource-limits)
- [Sources and stores](#sources-and-stores)
- [Service provider](#service-provider)
- [Known limits](#known-limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Upgrading from 1.x](#upgrading-from-1x)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

- **Recurrence by the RFC.** `RecurrenceRule` refuses what RFC 5545
  §3.3.10 forbids; the walk follows its table of BYxxx parts, with DTSTART
  as the first instance counted by COUNT, RDATE added, EXDATE taken out and
  overrides (RECURRENCE-ID) in place of the instances they move
  ([ADR-002](docs/adr/ADR-002-recurrence-on-the-wall-clock.md)).
- **On the wall clock.** A rule runs on the clock of its zone: an instance
  inside the hour clocks skip is ignored and not counted, an instance in
  the hour they repeat is the first of the two, and a duration of a day ends
  at the same time the next day.
- **Time zones from the IANA database.** IANA names are read on ext-date's
  database; any other TZID — Outlook's Windows names — on the VTIMEZONE that
  defines it; floating times and dates on the zone you name
  ([ADR-005](docs/adr/ADR-005-time-zones.md)).
- **Streams read strictly.** One VCALENDAR, VERSION:2.0, within limits of
  size, line length, components and depth; a value that does not parse is
  refused with the property it came from, never guessed
  ([ADR-003](docs/adr/ADR-003-reading-and-writing-icalendar-streams.md)).
- **Streams written for every reader.** VTIMEZONE for every TZID, UNTIL in
  UTC, CRLF and 75-octet folding; what the writer emits, the reader reads
  back to the same occurrences.
- **Free/busy.** Busy and free time in a window, open slots on a grid, and
  conflicts between bookings ([ADR-004](docs/adr/ADR-004-free-busy-slots-and-conflicts.md)).
- **Bounded work.** Every expansion has a budget of steps and of
  occurrences, so a hostile rule costs at most the budget.

## Requirements

| Requirement | Version |
|---|---|
| PHP | 8.4 or later, with ext-date and its time zone database |
| kariricode/contract | ^2.16 |
| kariricode/exception | `^2.1.14 || ^3.0` |
| psr/clock | ^1.0 |

## Installation

```bash
composer require kariricode/calendar
```

## Usage

Read an iCalendar document in a standalone PHP application. Save this
example as `quickstart.php` in the Composer project and run it from that
directory with `php quickstart.php`:

```php
require_once 'vendor/autoload.php';

use KaririCode\Calendar\Core\Ics\IcsReader;

$ics = implode("\r\n", [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Example//Calendar//EN',
    'BEGIN:VEVENT',
    'UID:team-meeting@example.com',
    'DTSTAMP:20261228T080000Z',
    'DTSTART:20261228T090000Z',
    'DTEND:20261228T093000Z',
    'SUMMARY:Team meeting',
    'END:VEVENT',
    'END:VCALENDAR',
    '',
]);

$calendar = (new IcsReader())->read($ics);
echo $calendar->events[0]->summary;
// Team meeting
```

For an actual export, pass the file's contents to the same reader.

Read a stream — a feed, an e-mail attachment, an upload — and expand it
over a window. Occurrences come out by start, with overrides in place of
the instances they move and excluded dates left out.

```php
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\TimeZone;

$calendar = (new IcsReader())->read(demo_ics('google.ics'));   // a Google Calendar export
$saoPaulo = new DateTimeZone('America/Sao_Paulo');
$week = new Period(new DateTimeImmutable('2026-12-28', $saoPaulo), new DateTimeImmutable('2027-01-04', $saoPaulo));
$occurrences = (new Expander())->occurrences($calendar, $week, TimeZone::named('America/Sao_Paulo'));

foreach ($occurrences as $occurrence) {
    echo $occurrence->start->format('D d/m H:i'), '  ', $occurrence->event->summary, "\n";
}
// Mon 28/12 09:00  Standup
// Wed 30/12 10:00  Standup (late)      ← an override moved it from 09:00
// Fri 01/01 09:00  Standup

assert(count($occurrences) === 3);
assert($occurrences[1]->recurrenceId?->format() === '20261230T090000');
```

The third argument is the zone floating times and all-day events are read
on; events with a zone keep theirs.

## Events in code

An event is a value: a UID, a start (`Moment`), an end or a duration, a
rule, additions (RDATE) and exclusions (EXDATE). The constructor refuses
what RFC 5545 forbids — an end before the start, a date end on a timed
event, DTEND with DURATION.

```php
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

$at = static fn(string $time): Moment => Moment::of(new DateTimeImmutable($time, new DateTimeZone('America/Sao_Paulo')));

$standup = new Event(
    uid: 'standup@example.com',
    start: $at('2026-12-21 09:00'),
    duration: Duration::parse('PT15M'),
    summary: 'Standup',
    rule: RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=MO,WE,FR;COUNT=5'),
    exclusions: [$at('2026-12-25 09:00')],
);
$december = new Period(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2027-01-01'));
$days = array_map(static fn(Occurrence $occurrence): string => $occurrence->start->format('D d'), (new Expander())->expand($standup, $december));

echo implode(', ', $days), "\n";   // Mon 21, Wed 23, Mon 28, Wed 30

assert($days === ['Mon 21', 'Wed 23', 'Mon 28', 'Wed 30']);   // COUNT=5 counts the 25th it excludes
```

Rules are read and written as RFC 5545 text; the parts come in any order
and go out with FREQ first:

```php
use KaririCode\Calendar\ValueObject\RecurrenceRule;

echo RecurrenceRule::parse('BYDAY=-1FR;FREQ=MONTHLY;BYMONTH=1,2,3,4,5,6,7,8,9,10,11')->format(), "\n";
// FREQ=MONTHLY;BYDAY=-1FR;BYMONTH=1,2,3,4,5,6,7,8,9,10,11

try {
    RecurrenceRule::parse('FREQ=WEEKLY;BYDAY=2MO');
} catch (KaririCode\Calendar\Exception\InvalidValueException $e) {
    echo $e->getMessage(), "\n";
    // [CAL_4920] The recurrence rule is not valid: an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO.
}
```

## Time zones

A weekly 09:00 meeting in New York stays at 09:00 when daylight time
starts; its offset changes instead.

```php
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\ValueObject\Duration;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

$sync = new Event(
    uid: 'sync@example.com',
    start: Moment::of(new DateTimeImmutable('2027-03-01 09:00', new DateTimeZone('America/New_York'))),
    duration: Duration::parse('PT30M'),
    rule: RecurrenceRule::parse('FREQ=WEEKLY;COUNT=3'),
);

foreach ((new Expander())->expand($sync, new Period(new DateTimeImmutable('2027-03-01Z'), new DateTimeImmutable('2027-04-01Z'))) as $occurrence) {
    echo $occurrence->start->format('Y-m-d H:i P'), "\n";
}
// 2027-03-01 09:00 -05:00
// 2027-03-08 09:00 -05:00
// 2027-03-15 09:00 -04:00
```

An Outlook invitation names a Windows zone that only its VTIMEZONE
defines; the reader builds the zone from that definition:

```php
use KaririCode\Calendar\Core\Ics\IcsReader;

$invite = (new IcsReader())->read(demo_ics('outlook.ics'))->events[0];

echo $invite->start->zone->id, "\n";                                   // Eastern Standard Time
echo $invite->start->dateTime()->format('D Y-m-d H:i P'), "\n";        // Mon 2026-11-02 09:00 -05:00
echo $invite->rule?->format($invite->start->zone), "\n";               // FREQ=WEEKLY;UNTIL=20270405T130000Z;BYDAY=MO;WKST=SU
```

Floating times and dates belong to no zone; the expander reads them on the
zone you pass, UTC when you pass none:

```php
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\TimeZone;

$birthday = (new IcsReader())->read(demo_ics('apple.ics'))->events[1];   // DTSTART;VALUE=DATE:19900310, yearly
$year = new Period(new DateTimeImmutable('2027-01-01Z'), new DateTimeImmutable('2028-01-01Z'));
[$occurrence] = (new Expander())->expand($birthday, $year, TimeZone::named('Asia/Tokyo'));

echo $occurrence->start->format(DATE_ATOM), ' → ', $occurrence->end->format(DATE_ATOM), "\n";
// 2027-03-10T00:00:00+09:00 → 2027-03-11T00:00:00+09:00
```

## Writing .ics

```php
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Core\Ics\IcsWriter;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

$review = new Event(
    uid: 'review@example.com',
    start: Moment::of(new DateTimeImmutable('2027-01-29 14:00', new DateTimeZone('Europe/Lisbon'))),
    end: Moment::of(new DateTimeImmutable('2027-01-29 15:00', new DateTimeZone('Europe/Lisbon'))),
    summary: 'Monthly review; bring numbers, please',
    rule: RecurrenceRule::parse('FREQ=MONTHLY;BYDAY=-1FR;UNTIL=20271231T235959'),
);
$ics = (new IcsWriter())->write(new Calendar(events: [$review]));   // file_put_contents('review.ics', $ics);

echo $ics;
// BEGIN:VCALENDAR
// VERSION:2.0
// PRODID:-//KaririCode//Calendar 1.0//EN
// CALSCALE:GREGORIAN
// BEGIN:VTIMEZONE
// TZID:Europe/Lisbon
// …the transitions of 2027 to 2037
// BEGIN:VEVENT
// UID:review@example.com
// DTSTAMP:…
// DTSTART;TZID=Europe/Lisbon:20270129T140000
// DTEND;TZID=Europe/Lisbon:20270129T150000
// RRULE:FREQ=MONTHLY;UNTIL=20271231T235959Z;BYDAY=-1FR
// SUMMARY:Monthly review\; bring numbers\, please
// END:VEVENT
// END:VCALENDAR

assert(str_contains($ics, "RRULE:FREQ=MONTHLY;UNTIL=20271231T235959Z;BYDAY=-1FR\r\n"));
assert((new IcsReader())->read($ics)->events[0]->summary === 'Monthly review; bring numbers, please');
```

Lines end in CRLF and fold at 75 octets. The writer stamps DTSTAMP with
the event's `stamp`, or with the clock you give it (`new IcsWriter($clock)`,
a PSR-20 clock), the system's in UTC by default.

## Free/busy, slots and conflicts

`Availability` answers over occurrences: busy and free time in a window,
slots of a given length on a grid, and the pairs of bookings that overlap.
An occurrence is busy when its event is opaque (TRANSP) and not cancelled
(STATUS); periods include their start and not their end, so meetings back
to back neither overlap nor conflict.

```php
use KaririCode\Calendar\Core\Availability;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\TimeZone;

$saoPaulo = new DateTimeZone('America/Sao_Paulo');
$workday = new Period(new DateTimeImmutable('2026-12-22 08:00', $saoPaulo), new DateTimeImmutable('2026-12-22 18:00', $saoPaulo));
$occurrences = (new Expander())->occurrences((new IcsReader())->read(demo_ics('google.ics')), $workday, TimeZone::named('America/Sao_Paulo'));
$availability = new Availability();

foreach ($availability->busy($occurrences, $workday) as $busy) {
    echo 'busy ', $busy->start->format('H:i'), '–', $busy->end->format('H:i'), "\n";   // busy 10:00–11:00
}

$slots = $availability->slots($occurrences, $workday, lengthSeconds: 5400, stepSeconds: 1800);
echo count($slots), ' slots of 1h30, the first at ', $slots[0]->start->format('H:i'), "\n";   // 14 slots of 1h30, the first at 08:00

assert(count($slots) === 14);
assert(count($availability->free($occurrences, $workday)) === 2);
```

```php
use KaririCode\Calendar\Core\Availability;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Occurrence;

$booking = static fn(string $room, string $from, string $to): Occurrence => new Occurrence(
    event: new Event(uid: $room . $from, start: Moment::parse('20261222T000000Z'), summary: $room),
    start: new DateTimeImmutable('2026-12-22 ' . $from . 'Z'),
    end: new DateTimeImmutable('2026-12-22 ' . $to . 'Z'),
);

foreach ((new Availability())->conflicts([$booking('Design review', '09:00', '10:30'), $booking('1:1', '10:00', '10:30'), $booking('Lunch', '10:30', '11:30')]) as $conflict) {
    echo $conflict->first->event->summary, ' × ', $conflict->second->event->summary, ' for ', $conflict->overlap->seconds() / 60, " min\n";
}
// Design review × 1:1 for 30 min
```

## Resource limits

`CalendarLimits` bounds what one stream and one expansion may cost. The
defaults hold a busy calendar of several years and refuse input built to
exhaust the process.

| Limit | Default | Bounds |
|---|---|---|
| `maxBytes` | 4 MiB | the size of a stream |
| `maxLineBytes` | 256 KiB | an unfolded content line |
| `maxComponents` | 20 000 | the components of a stream |
| `maxDepth` | 8 | the nesting of components |
| `maxOccurrences` | 10 000 | the occurrences of one expansion; the slots and conflicts of one call |
| `maxSteps` | 2 000 000 | the steps the rules of one expansion may walk |

```php
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

$everySecond = new Event(uid: 'noisy', start: Moment::parse('20260101T000000Z'), rule: RecurrenceRule::parse('FREQ=SECONDLY'));
$year = new Period(new DateTimeImmutable('2026-01-01Z'), new DateTimeImmutable('2027-01-01Z'));

try {
    (new Expander(new CalendarLimits(maxOccurrences: 1000)))->expand($everySecond, $year);
} catch (ExpansionLimitException $e) {
    echo $e->getMessage(), "\n";
    // [CAL_4921] The expansion would return more than 1000 occurrences; ask for a shorter window.
}
```

## Sources and stores

The package reads `.ics` itself. Providers — the Google Calendar API,
Microsoft Graph, CalDAV, a database — implement `EventSource` and
`EventStore` in packages of their own and hand `Event` values to the core:

```php
use KaririCode\Calendar\Contract\EventSource;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Calendar\ValueObject\Period;
use KaririCode\Calendar\ValueObject\RecurrenceRule;

final class BookingTable implements EventSource
{
    /** @param list<array{id: int, starts_at: string, rule: ?string}> $rows */
    public function __construct(private array $rows) {}

    public function events(Period $window): iterable
    {
        foreach ($this->rows as $row) {
            yield new Event(
                uid: 'booking-' . $row['id'] . '@example.com',
                start: Moment::of(new DateTimeImmutable($row['starts_at'])),
                rule: $row['rule'] === null ? null : RecurrenceRule::parse($row['rule']),
            );
        }
    }
}
```

## Service provider

`CalendarServiceProvider` registers the reader, the writer, the expander
and the availability, under the same limits, in a kariricode/contract
container.

```php
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Provider\CalendarServiceProvider;
use KaririCode\Contract\DI\BindableContainer;

$container = new class implements BindableContainer {
    /** @var array<string, mixed> */
    private array $instances = [];

    public function get(string $id): mixed { return $this->instances[$id] ?? null; }
    public function has(string $id): bool { return isset($this->instances[$id]); }
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void {}
    public function instance(string $abstract, mixed $value): void { $this->instances[$abstract] = $value; }
};

(new CalendarServiceProvider(new CalendarLimits(maxBytes: 1_048_576)))->register($container);

echo $container->get(IcsReader::class) instanceof IcsReader ? 'bound' : '?', "\n";   // bound
echo $container->get(Expander::class) instanceof Expander ? 'bound' : '?', "\n";     // bound
```

kariricode/framework 6.1 boots `CalendarServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Known limits

- No iTIP or iMIP: METHOD, ATTENDEE and ORGANIZER are left aside, and
  VTODO, VJOURNAL, VFREEBUSY and VALARM are not modelled.
- RDATE of type PERIOD, EXRULE and RECURRENCE-ID with RANGE are refused.
- The Gregorian calendar only: no RSCALE or SKIP (RFC 7529), no leap
  seconds.
- Properties the model has no place for do not survive a read and a write.
- A VTIMEZONE rule without COUNT is followed to 2199; the writer describes
  a zone for ten years past its last use.

[SPEC-001 §10](docs/spec/SPEC-001-calendar.md#10-known-limits) lists them
with their reasons.

## Architecture

| Path | Files | Role |
|---|---|---|
| `src/Core` | 3 | `Expander`, `Availability`, and `SystemClock` (`@internal`) |
| `src/Core/Ics` | 13 | `IcsReader`, `IcsWriter`; the line reader, the parser, the value readers, the zone reader and writer (`@internal`) |
| `src/Core/Recurrence` | 12 | the walk of rules, the recurrence set, lengths, bounds and the budget (`@internal`) |
| `src/Configuration` | 1 | `CalendarLimits` |
| `src/ValueObject` | 10 | `Calendar`, `Event`, `Moment`, `TimeZone`, `RecurrenceRule`, `WeekdayNum`, `Duration`, `Period`, `Occurrence`, `Conflict` |
| `src/Enum` | 4 | `Frequency`, `Weekday`, `EventStatus`, `Transparency` |
| `src/Exception` | 25 | `CalendarCode`, `CalendarException`, the interfaces `StreamRejectedException` and `InvalidValueException`, and one final exception per failure |
| `src/Contract` | 2 | `EventSource`, `EventStore` |
| `src/Provider` | 1 | `CalendarServiceProvider` |

Details: [docs/README.md](docs/README.md). Quality gates and measured
results: [QD-V480](docs/quality/QD-V480-COMPLIANCE.md). Working on the
package: [CONTRIBUTING.md](CONTRIBUTING.md). Security policy:
[SECURITY.md](SECURITY.md).

## Ecosystem

```text
.ics ─▶ IcsReader ─▶ Calendar ─▶ Expander(window, zone) ─▶ Occurrence[] ─▶ Availability
          │            ▲             ├─ RecurrenceRule walk, on the wall clock      ├─ busy / free
          │            │             ├─ RDATE, EXDATE, overrides                    ├─ slots
          │      EventSource         └─ TimeZone: IANA, VTIMEZONE, floating          └─ conflicts
          │      (Google, Graph, CalDAV, database: packages of their own)
          └─ IcsWriter ◀─ Calendar
kariricode/exception ^2.1.14   family bases · CAL 4900–4999
```

The package reads and writes strings and returns values; it holds no state
between calls and needs no framework.

## Errors

Codes come from block 4900–4999, which `CODE-BLOCKS.md` of
`kariricode/exception` registers for kariricode/calendar under the prefix
CAL. `$e->errorCode` is the `CalendarCode` case and `getCode()` its
integer. Messages start with `[CAL_49xx]` and name the rule that failed,
the limits of the package, the number of a content line and the names RFC
5545 gives properties, components and rule parts; never a value the stream
or the caller gave (Specification E-047). Every failure is one final class,
whose private constructor fixes its code, on the kariricode/exception base
of its family; each named constructor states one rule, and what varies is
typed data on the failure (`$contentLine`, `$column`, `$limit`, `$property`,
`$component`, `$part`, `$timeZone`, `$uid`, `$setting`, …). Every exception
implements `CalendarException`; `StreamRejectedException` takes the
failures of a stream that cannot be read and `InvalidValueException` those
of a value that breaks a rule
([ADR-006](docs/adr/ADR-006-exceptions-and-the-cal-code-block.md),
[ADR-007](docs/adr/ADR-007-one-class-per-failure.md)).

| Code | `CalendarCode` case | Exception (family) | Named constructors | Meaning |
|---|---|---|---|---|
| CAL_4900 | `EmptyStream` | `EmptyStreamException` (Protocol) | `noContent` | the stream is empty |
| CAL_4901 | `StreamTooLarge` | `StreamTooLargeException` (Protocol) | `beyond` | larger than `maxBytes` |
| CAL_4902 | `InvalidEncoding` | `InvalidEncodingException` (Protocol) | `notUtf8`, `holdsNul` | not UTF-8, or a NUL byte |
| CAL_4903 | `MalformedLine` | `MalformedLineException` (Protocol) | `startsFolded`, `controlCharacter`, `nameExpected`, `equalsExpected`, `colonExpected`, `componentNameExpected` | a content line out of the grammar of §3.1 |
| CAL_4904 | `LineTooLong` | `LineTooLongException` (Protocol) | `beyond` | an unfolded line longer than `maxLineBytes` |
| CAL_4905 | `UnbalancedComponent` | `UnbalancedComponentException` (Protocol) | `wrongEnd`, `notClosed`, `outsideComponent` | a BEGIN without END, an END that closes another, a property outside |
| CAL_4906 | `TooManyComponents` | `TooManyComponentsException` (Protocol) | `beyond` | more than `maxComponents` |
| CAL_4907 | `NestingTooDeep` | `NestingTooDeepException` (Protocol) | `beyond` | deeper than `maxDepth` |
| CAL_4908 | `MissingProperty` | `MissingPropertyException` (Protocol) | `in`, `noObservance` | a required property absent: VERSION, UID, DTSTART, TZID… |
| CAL_4909 | `DuplicateProperty` | `DuplicatePropertyException` (Protocol) | `in` | a property that may appear once appears twice |
| CAL_4910 | `InvalidPropertyValue` | `InvalidPropertyValueException` (Protocol) | `notInteger`, `notUtcOffset`, `notDuration`, `notOneMoment`, `notMomentType`, `notMomentText`, `typeMismatch`, `unknownStatus`, `unknownTransparency` | a value that does not parse |
| CAL_4911 | `UnsupportedVersion` | `UnsupportedVersionException` (Protocol) | `notRfc5545` | VERSION other than 2.0 |
| CAL_4912 | `UnsupportedFeature` | `UnsupportedFeatureException` (Protocol) | `periodValues`, `calendarScale`, `exrule`, `rangedRecurrenceId` | EXRULE, RDATE of type PERIOD, RANGE, another CALSCALE |
| CAL_4913 | `NotACalendar` | `NotACalendarException` (Protocol) | `noContentLine`, `contentAfterEnd`, `otherRoot` | not exactly one VCALENDAR |
| CAL_4920 | `InvalidRule` | `InvalidRuleException` (Validation) | `frequencyMissing`, `unknownFrequency`, `unknownWeekStart`, `notPositiveInteger`, `outOfRange`, `outOfRangeOrZero`, `countWithUntil`, `ordinalDayFrequency`, `monthDayWeekly`, `yearDayFrequency`, `weekNoNotYearly`, `bySetPosAlone`, `notNameValue`, `repeatedPart`, `unknownPart`, `notIntegerList`, `untilNotMoment`, `ordinalOutOfRange`, `notWeekdayNum` | a recurrence rule RFC 5545 forbids |
| CAL_4921 | `ExpansionLimit` | `ExpansionLimitException` (ResourceExhausted) | `occurrences`, `iterations` | past `maxSteps` or `maxOccurrences` |
| CAL_4940 | `InvalidPeriod` | `InvalidPeriodException` (Validation) | `durationOutOfRange`, `notDuration`, `endsBeforeStart`, `occurrenceEndsBeforeStart`, `notADate`, `notMomentText`, `notTimeOfDay`, `yearOutOfRange` | a period, a date, a time or a duration out of its range |
| CAL_4941 | `UnknownTimeZone` | `UnknownTimeZoneException` (Validation) | `notInDatabase`, `offsetOutOfRange`, `idNotUtf8`, `definedOffsetOutOfRange`, `transitionsOutOfOrder` | a TZID neither in the IANA database nor defined by the stream, or one that is not UTF-8 |
| CAL_4942 | `InvalidEvent` | `InvalidEventException` (Validation) | `productIdNotText`, `sharedUid`, `sharedRecurrence`, `uidNotText`, `textNotUtf8`, `negativeSequence`, `endAndDuration`, `allDayPartOfDay`, `endOfAnotherKind`, `endBeforeStart`, `additionOfAnotherKind`, `allDayExcludesTimes` | an event that breaks a rule: its UID, its text, its end, its additions |
| CAL_4960 | `InvalidRequest` | `InvalidRequestException` (Validation) | `slotTooShort` | a scheduling request out of its rules |
| CAL_4980 | `InvalidSetting` | `CalendarConfigurationException` (Configuration) | `outOfRange` | a limit out of its range |

```php
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Exception\CalendarCode;
use KaririCode\Calendar\Exception\CalendarException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\Exception\UnsupportedVersionException;

try {
    (new IcsReader())->read("BEGIN:VCALENDAR\r\nVERSION:1.0\r\nEND:VCALENDAR\r\n");
} catch (CalendarException $e) {
    echo $e->getMessage(), "\n";   // [CAL_4911] The calendar has a VERSION other than "2.0"; only RFC 5545 is read.
    var_dump($e instanceof StreamRejectedException, $e->errorCode === CalendarCode::UnsupportedVersion);   // bool(true) bool(true)
    var_dump($e instanceof UnsupportedVersionException ? $e->version : null);   // string(3) "1.0"
}
```

## Upgrading from 1.x

2.0.0 keeps the codes, the families and the meaning of every failure, and
`catch` of the four names of 1.x keeps working: `StreamRejectedException`
and `InvalidValueException` are now interfaces of their blocks. What
changes is how a failure is built: the named constructors of 1.x are gone,
each code has its own final class, and no message repeats a value the
stream or the caller gave ([ADR-007](docs/adr/ADR-007-one-class-per-failure.md)).

| 1.x | 2.0 |
|---|---|
| `StreamRejectedException::empty()` | `EmptyStreamException::noContent()` |
| `StreamRejectedException::tooLarge($limit)` | `StreamTooLargeException::beyond($limit)` |
| `StreamRejectedException::encoding()` | `InvalidEncodingException::notUtf8()`, `holdsNul()` |
| `StreamRejectedException::malformedLine($line, $rule)` | `MalformedLineException::startsFolded()`, `controlCharacter()`, `nameExpected()`, `equalsExpected()`, `colonExpected()`, `componentNameExpected()` |
| `StreamRejectedException::lineTooLong($line, $limit)` | `LineTooLongException::beyond($line, $limit)` |
| `StreamRejectedException::unbalanced($line, $rule)` | `UnbalancedComponentException::wrongEnd()`, `notClosed()`, `outsideComponent()` |
| `StreamRejectedException::tooManyComponents($limit)` | `TooManyComponentsException::beyond($limit)` |
| `StreamRejectedException::nestingTooDeep($line, $limit)` | `NestingTooDeepException::beyond($line, $limit)` |
| `StreamRejectedException::missingProperty($property, $component)` | `MissingPropertyException::in($property, $component)`, `noObservance()` |
| `StreamRejectedException::duplicateProperty($property, $component)` | `DuplicatePropertyException::in($property, $component)` |
| `StreamRejectedException::invalidValue($property, $reason)` | `InvalidPropertyValueException::notInteger()`, `notUtcOffset()`, `notDuration()`, `notOneMoment()`, `notMomentType()`, `notMomentText()`, `typeMismatch()`, `unknownStatus()`, `unknownTransparency()` |
| `StreamRejectedException::unsupportedVersion($version)` | `UnsupportedVersionException::notRfc5545($version)` |
| `StreamRejectedException::unsupported($feature)` | `UnsupportedFeatureException::periodValues()`, `calendarScale()`, `exrule()`, `rangedRecurrenceId()` |
| `StreamRejectedException::notACalendar()` | `NotACalendarException::noContentLine()`, `contentAfterEnd()`, `otherRoot()` |
| `InvalidValueException::invalidRule($reason)` | the 19 named constructors of `InvalidRuleException` |
| `InvalidValueException::invalidPeriod($reason)` | the 8 named constructors of `InvalidPeriodException` |
| `InvalidValueException::unknownTimeZone($id)` | `UnknownTimeZoneException::notInDatabase()`, `offsetOutOfRange()`, `idNotUtf8()`, `definedOffsetOutOfRange()`, `transitionsOutOfOrder()` |
| `InvalidValueException::invalidEvent($reason)` | the 12 named constructors of `InvalidEventException` |
| `InvalidValueException::invalidRequest($reason)` | `InvalidRequestException::slotTooShort()` |
| `ExpansionLimitException::occurrences()`, `iterations()` | unchanged; the budget is `$limit` |
| `CalendarConfigurationException::invalidSetting($setting, $rule)` | `CalendarConfigurationException::outOfRange($setting, $maximum)` |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and
ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record,
measured on the CI run of the revision, is
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | CAL 4900–4999 |

The documents it follows: RFC 5545 and RFC 6868, the IANA time zone
database as shipped in ext-date, and ISO 8601 for week numbers
([SPEC-001 §1](docs/spec/SPEC-001-calendar.md#1-scope)). The ASVS 5.0
requirements the package touches, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 47 `@api` types are covered: within 2.x, a release does not remove or
rename a type, a public method, a public property, a constant or an enum
case, and does not change a signature in a way that breaks a caller
(KaririCode Specification 4.8 §32.3). The promise also covers the codes of
`CalendarCode` and the defaults of `CalendarLimits`, which a release may
only make stricter in a major version. Message texts are not part of it;
the 24 types of `Core\Recurrence`, the helpers of `Core\Ics` and
`Core\SystemClock` are `@internal`.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`): `devkit.php` pins them, `devkit.lock` locks what they install,
and they run the configs committed at the root; `require-dev` is empty.
Install the [admitted DevKit 1.14.0 release](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.14.0)
on PHP 8.4, verifying its signed tag, release provenance, SHA-256 and attestation.
It embeds Specification 4.10.1 and its first-party E-099 cognitive rule, retaining
the same method ceiling. The historical component declaration remains unchanged
pending independent admission.

```bash
composer install    # the runtime, from composer.lock
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer check      # every gate CI runs, in order
composer security   # validate, audit of both locks, secret scan
composer sbom       # CycloneDX 1.5 to sbom.cdx.json
```

| Composer script | Runs | Checks |
|---|---|---|
| `cs-check`, `cs-fix` | `kcode cs:fix --check`, `kcode cs:fix` | PER Coding Style 3.0 |
| `phpstan` | `kcode run phpstan analyse` | PHPStan at level max, no baseline |
| `psalm` | `kcode run psalm` | Psalm at error level 1, no baseline |
| `complexity` | `kcode complexity` | the budgets of Spec §13 |
| `perf-audit` | `kcode perf:audit` | the loops of Spec §13.3 |
| `test`, `test-unit`, `test-conformance` | `kcode test` | every suite, or one |
| `mutation` | `kcode run infection` | MSI and covered MSI of at least 80%, over the unit suite |
| `check` | the scripts above, in CI order | every gate |
| `security` | `composer audit` of both locks, `kcode secret:scan` | advisories and secrets |
| `sbom` | `kcode sbom` | a CycloneDX 1.5 SBOM |
| `assure` | `kcode assure` | the gates of `check` and the dependency audit, as one decision |

`tests/Fixture/Dateutil/generate.py` regenerates the python-dateutil
oracle; `kcode docs:examples:run` runs the PHP examples of this README with
the exports of `tests/Fixture/Ics`.

## Documentation

- [SPEC-001: kariricode/calendar 2.0.0](docs/spec/SPEC-001-calendar.md)
- [Architecture decision records](docs/adr) (7)
- [QD-V480-COMPLIANCE: kariricode/calendar](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/calendar](docs/quality/QD-V460-COMPLIANCE.md)
- [KaririCode\Calendar — Documentation](docs/README.md)

## Security

A stream comes from outside — a feed, an attachment, an upload — and so do
the rules inside it. The package reads it within limits of size, line
length, components and depth, refuses what it cannot read correctly, and
walks every rule within a budget of steps and occurrences. See
[SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
requirement map.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/calendar/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
