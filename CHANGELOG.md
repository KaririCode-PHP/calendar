# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
