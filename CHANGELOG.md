# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `IcsWriter` takes `CalendarLimits` as a second argument and stops at `maxBytes` and `maxLineBytes`.
- `TimeZone::isDefined()`, and `$startIsDate` on `RecurrenceRule::format()`.

### Fixed

- The writer gives the second of two time zones with one id a TZID of its own. Events of two files that define one
  name in two ways moved to another time.
- The writer describes a zone that only a file defines for every year it knows when an event on it has no end. Such
  an event could be an hour off after ten years. The year of an UNTIL counts as a year in which a zone is used.
- The UNTIL of an all-day event is written as a date. A time west of UTC gave one more day after a write and a read.

### Performance

- The reader takes the lines one by one and keeps only what the package reads: an ordinary export takes about five
  times its size in memory instead of twenty.
- HOURLY, MINUTELY and SECONDLY rules walk two to ten times faster for the same steps.

### Breaking changes

- `CalendarLimits` has lower defaults: `maxBytes` 1 MiB instead of 4 MiB, and `maxSteps` 500,000 instead of
  2,000,000. A stream of a stranger then fits in PHP's default `memory_limit` of 128 MB. Raise them for larger
  calendars that you trust.
- A stream that defines a TZID in two different ways is refused with `CAL_4910`
  (`InvalidPropertyValueException::timeZoneDefinedTwice()`) when an event names it. The last definition counted
  until now, and the events of the other one moved to another time.

## [2.2.0] - 2026-12-28

### Security

- Reading and expanding a calendar from outside stay within `CalendarLimits`. A recurrence rule, also one of
  a `VTIMEZONE`, could use far more memory or time than its steps counted, and end the process. A period now
  pays its steps before its times are built, and `BYSETPOS` builds only the times that its positions name.
  Long folded lines and repeated parameters are read in linear time.
- **`maxSteps` can refuse a calendar that 2.1.1 accepted** (`CAL_4921`), because each transition of a
  `VTIMEZONE` rule costs twenty steps more. A time zone of Outlook takes 13 800 steps instead of 1 800, so
  with the defaults one stream can use 144 of them instead of 1 111. A rule with `BYSETPOS` takes one step
  more for each position that adds no time to a period, such as the fifth Monday in a month with four. The
  defaults keep their values. If you lowered `maxSteps`, or read files that define many time zones, give
  `CalendarLimits` a higher value.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- The tests that check a refusal form the PHPUnit group `fail-closed`, and
  `composer security` runs it.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Fixed

- Composer requires `ext-mbstring`: events, time zones and the .ics text call it, so an installation without
  it failed at run time.

### Documentation

- The README says how much memory and time the default limits allow, and which value of `maxBytes` fits PHP's
  default `memory_limit`. It also names two limits of time zones that only a file defines: ten years after the
  last use, and one definition for each TZID.
- SECURITY.md names the remaining risks and the deadlines for security corrections.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101), and its
  quickstart is one self-contained iCalendar example.

## [2.1.1] - 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [2.1.0] - 2026-12-18

### Added

- `CalendarServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [2.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: one final class per
failure, one named constructor per rule, typed data instead of text, and no
message that repeats a value the stream or the caller gave (ADR-007). Codes
and families keep their meaning; the README maps every 1.x factory to its
2.0 named constructors.

### Changed

- **Breaking:** each `CalendarCode` case has its own final class, whose
  private constructor fixes the code: 19 classes replace the shared
  `StreamRejectedException` (4900–4913) and `InvalidValueException` (4920,
  4940–4942, 4960), which become interfaces of `CalendarException`, so a
  `catch` of them keeps working. `ExpansionLimitException` and
  `CalendarConfigurationException` no longer take the code in their
  constructor.
- **Breaking:** no named constructor takes the text of its message:
  `invalidRule($reason)`, `invalidPeriod($reason)`, `invalidEvent($reason)`,
  `invalidRequest($reason)`, `malformedLine($line, $rule)`,
  `unbalanced($line, $rule)`, `invalidValue($property, $reason)`,
  `unsupported($feature)` and `invalidSetting($setting, $rule)` split into
  84 named constructors in all, one per rule, such as
  `InvalidRuleException::countWithUntil()` and
  `MalformedLineException::colonExpected($line, $column)`.
- **Breaking:** no message repeats a value the stream or the caller gave: a
  date, a time, a duration, a UID, a TZID, a VERSION, a CALSCALE, a rule
  part as written (E-047). What varies is typed data on the failure
  (`$contentLine`, `$column`, `$limit`, `$property`, `$component`, `$part`,
  `$timeZone`, `$offset`, `$uid`, `$setting`, …); a TZID that is not UTF-8 is
  not kept.
- Texts that joined two rules are two rules each: a stream that is not
  UTF-8 or holds a NUL byte, a rule part repeated or unknown, a time zone
  the stream defines with an offset beyond a day or transitions out of
  order, two events with one UID with or without a recurrence id. An
  INTERVAL or a COUNT out of range names its range.
- A DURATION or a DATE-TIME property that does not parse, and an UNTIL that
  does not, keep the refusal of `Duration` or `Moment` as their previous
  exception.
- Tests carry `#[Test]` and no `test` prefix (§19.8); `ExceptionShapeTest`
  and `TestNamesTest` check §8.4 and §19.8, and `NamedConstructorsTest` the
  code, the message and the data of every named constructor.

### Added

- Devkit 1.9.0 in CI, pinned by its SHA-256.

## [1.0.0] — 2026-12-17

The first release: the iCalendar core of the ecosystem, with recurrence
rules expanded across time zones, `.ics` reading and writing, and
free/busy.

### Added

- `RecurrenceRule`, `WeekdayNum`, `Frequency` and `Weekday`: RECUR values
  read in any order, written with FREQ first, and refused when RFC 5545
  §3.3.10 forbids them.
- `Expander`: the recurrence set of RFC 5545 §3.8.5.3 — DTSTART first and
  counted, RRULE, RDATE, EXDATE, overrides by RECURRENCE-ID — on the wall
  clock of each event's zone, with gaps ignored and overlaps read on their
  first instant; a walk ported from python-dateutil and checked against it
  ([ADR-002](docs/adr/ADR-002-recurrence-on-the-wall-clock.md)).
- `TimeZone` and `Moment`: UTC, floating, fixed, IANA and stream-defined
  zones; DATE and DATE-TIME values in their three forms
  ([ADR-005](docs/adr/ADR-005-time-zones.md)).
- `IcsReader` and `IcsWriter`: one VCALENDAR read within limits and written
  with VTIMEZONE, CRLF and 75-octet folding
  ([ADR-003](docs/adr/ADR-003-reading-and-writing-icalendar-streams.md)).
- `Availability`: busy and free time, slots on a grid and conflicts
  ([ADR-004](docs/adr/ADR-004-free-busy-slots-and-conflicts.md)).
- `CalendarLimits`, `EventSource`, `EventStore` and
  `CalendarServiceProvider`.
- `CalendarCode` (CAL 4900–4999) and four exceptions on the families of
  kariricode/exception 2.1.14
  ([ADR-006](docs/adr/ADR-006-exceptions-and-the-cal-code-block.md)).
- The conformance suite of the Specification 4.6.0: types, docblocks,
  imports, records, named arguments, the project structure and the code
  block registry.

[1.0.0]: https://github.com/KaririCode-PHP/calendar/releases/tag/v1.0.0
