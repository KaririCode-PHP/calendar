# KaririCode\Calendar — Documentation

Where each decision about `kariricode/calendar` 2.x is written down, and how to verify it. The package follows KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1, and builds on ext-date and kariricode/exception.

## Architecture

```text
   read(.ics) ─▶ LineReader: size, UTF-8, unfolding, line length            ADR-003
       ├─ ComponentParser: one VCALENDAR, balance, count, depth             ADR-003
       ├─ Zones: IANA name ─▶ ext-date · other TZID ─▶ ZoneReader           ADR-005
       └─ EventReader + Values ─▶ Event ─▶ Calendar
   occurrences(Calendar, window, zone)                                      ADR-002
       ├─ RecurrenceSet: DTSTART, RRULE, RDATE, EXDATE, COUNT, UNTIL
       │   ├─ Plan ─▶ Walker: periods, DayMatcher / DirectDays, BYSETPOS
       │   └─ the zone: gaps ignored, overlaps first, Length, Bound
       ├─ overrides in place of the instances they name
       └─ Budget: steps and occurrences per call
   Availability: busy, free, slots, conflicts                               ADR-004
   write(Calendar) ─▶ ZoneWriter + EventWriter ─▶ Text: escape, fold, CRLF  ADR-003
   errors → CalendarException: one final class per code, [CAL_49xx]     ADR-006, ADR-007
```

## Documents

| Document | Question it answers |
|---|---|
| [ADR-001](adr/ADR-001-a-calendar-core-on-ext-date.md) | Why a core on ext-date, with providers as contracts and without iTIP |
| [ADR-002](adr/ADR-002-recurrence-on-the-wall-clock.md) | How rules are walked, what the recurrence set holds, and where the package differs from python-dateutil |
| [ADR-003](adr/ADR-003-reading-and-writing-icalendar-streams.md) | What the reader refuses, what it reads leniently, and how the writer writes |
| [ADR-004](adr/ADR-004-free-busy-slots-and-conflicts.md) | What counts as busy, and how free time, slots and conflicts are found |
| [ADR-005](adr/ADR-005-time-zones.md) | Which zone a TZID names, how VTIMEZONE is read and written, and floating times |
| [ADR-006](adr/ADR-006-exceptions-and-the-cal-code-block.md) | Which family each exception belongs to, and how the CAL block is laid out |
| [ADR-007](adr/ADR-007-one-class-per-failure.md) | Why each code has its own final class, each rule its named constructor, and no message repeats a value it was given |
| [SPEC-001](spec/SPEC-001-calendar.md) | Normative behaviour: the types, reading, recurrence, zones, writing, availability and the known limits |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 2.2.0 against Specification 4.11.0 |
| [QD-V480](quality/QD-V480-COMPLIANCE.md) | Specification 4.8.1 gate evidence, with its status |
| [Exception 3 compatibility](quality/QD-EXCEPTION-3-COMPATIBILITY.md) | Historical: the checks with `kariricode/exception` 2.x and 3.x, before 2.2.0 required 3.x |
| [QD-V460](quality/QD-V460-COMPLIANCE.md) | Specification 4.6.0 gate evidence, with its status |
| [SECURITY](../SECURITY.md) | How to report a vulnerability; the threat model and the ASVS map |

## ARFA 1.3 — declared level 1

| Principle | Status | Evidence |
|---|---|---|
| P1 Immutable State | met | every class but the exceptions, the budget of an expansion and the zone cache of a stream is `final readonly`; values are checked in their constructors, as SpecConformanceTest checks |
| P2 Reactive Flow | level 2 | not in this package: each call reads a string or expands a window and returns |
| P3 Adaptive Context | level 2 | not in this package |
| P4 Protocol Agnosticism | met | the package reads and writes strings and returns values; providers are contracts |
| P5 Continuous Observability | not applicable | recommended at level 1; the package exports no telemetry, and every refusal carries a code |

## Layout

```text
kariricode-calendar/
├── src/                     the roles of Specification §31
│   ├── Core/                Expander, Availability, SystemClock (@internal)
│   │   ├── Ics/             IcsReader, IcsWriter, and the parser and writers behind them (@internal)
│   │   └── Recurrence/      the walk, the recurrence set and the budget (@internal)
│   ├── Configuration/       CalendarLimits
│   ├── Contract/            EventSource, EventStore
│   ├── Enum/                Frequency, Weekday, EventStatus, Transparency
│   ├── Exception/           CalendarCode, CalendarException, two block interfaces, one final class per code
│   ├── Provider/            CalendarServiceProvider
│   └── ValueObject/         Calendar, Event, Moment, TimeZone, RecurrenceRule, Period…
├── tests/
│   ├── Unit/                each part, the examples of RFC 5545, the dateutil oracle
│   ├── Conformance/         Specification 4.11.0 rules over src/, §8.4, §19.8, §30 and §31, the code block registry
│   ├── Documentation/       the prelude of the README's examples
│   ├── Fixture/             exports of Google, Outlook and Apple; the dateutil oracle and its script
│   └── Support/             a fixed clock and builders of streams
└── docs/                    ADRs, SPEC-001, the quality record
```

## Verifying

```bash
composer check                      # every gate, in CI order
kcode test --testsuite=unit         # the behaviour, rule by rule of SPEC-001
kcode test --testsuite=conformance  # Specification 4.11.0 over src/, §8.4, §19.8, §30, §31 and the registry
kcode docs:examples:run             # the PHP examples of the README
python3 tests/Fixture/Dateutil/generate.py > tests/Fixture/Dateutil/rrule.json   # the oracle, again
```
