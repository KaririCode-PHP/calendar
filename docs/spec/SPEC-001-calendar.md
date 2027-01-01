# SPEC-001 — kariricode/calendar 2.x

**Status:** Accepted
**Date:** 2026-12-18
**Specification:** KaririCode Specification 4.11.0, ARFA 1.3 level 1

The normative behaviour of the package. "MUST" and "MUST NOT" are used as in
RFC 2119; each rule names the test class that checks it.

## 1. Scope

The package is the iCalendar core of the ecosystem: events and their
recurrence, expanded into occurrences across time zones; the reading and
writing of `.ics` streams; free/busy, free slots and conflicts. Providers —
Google Calendar, Microsoft Graph, CalDAV, databases — are contracts for
packages of their own ([ADR-001](../adr/ADR-001-a-calendar-core-on-ext-date.md)).
It follows these editions:

| Document | Edition | Used for |
|---|---|---|
| RFC 5545, iCalendar | September 2009 | the content lines (§3.1), the value types (§3.3), VCALENDAR, VEVENT and VTIMEZONE (§3.4, §3.6), recurrence (§3.3.10, §3.8.5) |
| RFC 6868, Parameter Value Encoding | February 2013 | carets in parameter values |
| IANA Time Zone Database | as shipped in ext-date (2026f in the CI run) | IANA zones |
| ISO 8601-1:2019 | 2019 | week numbers for BYWEEKNO |
| PSR-20 | Clock | the stamp the writer puts on events |

## 2. Types

The `@api` types — the promise of §32.3 of the Specification — are:

| Namespace | Types |
|---|---|
| `Core` | `Expander`, `Availability` |
| `Core\Ics` | `IcsReader`, `IcsWriter` |
| `Configuration` | `CalendarLimits` |
| `ValueObject` | `Calendar`, `Event`, `Moment`, `TimeZone`, `RecurrenceRule`, `WeekdayNum`, `Duration`, `Period`, `Occurrence`, `Conflict` |
| `Enum` | `Frequency`, `Weekday`, `EventStatus`, `Transparency` |
| `Contract` | `EventSource`, `EventStore` |
| `Exception` | `CalendarCode`, `CalendarException`, the interfaces `StreamRejectedException` and `InvalidValueException`, and the 21 final exceptions of §9 |
| `Provider` | `CalendarServiceProvider` |

The 26 types of `Core\Recurrence`, `Core\Ics` other than the reader and the
writer, and `Core\SystemClock` are `@internal`. Every class is final and,
except the exceptions, `Core\Recurrence\Budget` and `Core\Ics\Zones`,
readonly (`SpecConformanceTest`).

## 3. Reading a stream

1. A stream MUST be refused when it is empty, larger than `maxBytes`, not
   UTF-8 or holds a NUL byte (`IcsReaderTest`).
2. Lines MUST be unfolded (a line starting with a space or a tab continues
   the one before) in time linear in the stream; CRLF, LF and CR all end a
   line; a leading byte order mark and blank lines are skipped; an unfolded
   line longer than `maxLineBytes` MUST be refused (`IcsReaderTest`).
3. A content line MUST follow the grammar of RFC 5545 §3.1; parameter
   values are quoted or plain, several separated by commas, with RFC 6868
   carets decoded; no part holds a control character other than a tab
   (`IcsReaderTest`).
4. The stream MUST hold exactly one VCALENDAR, with balanced BEGIN and END,
   no more than `maxComponents` components and no deeper than `maxDepth`
   (`IcsReaderTest`).
5. VCALENDAR MUST carry VERSION:2.0; CALSCALE, when present, MUST be
   GREGORIAN; PRODID is read when present (`IcsReaderTest`).
6. A VEVENT MUST carry UID and DTSTART. DTEND, DURATION, SUMMARY,
   DESCRIPTION, LOCATION, STATUS, TRANSP, SEQUENCE, DTSTAMP, RRULE and
   RECURRENCE-ID MUST appear at most once; RDATE and EXDATE may repeat and
   hold lists. Other properties and components are left aside
   (`IcsReaderTest`).
7. EXRULE, RDATE of type PERIOD and RECURRENCE-ID with RANGE MUST be
   refused (`IcsReaderTest`).
8. A DATE or DATE-TIME value MUST agree with its VALUE parameter when there
   is one; without it the text decides. TEXT is unescaped (`\n`, `\\`, `\;`,
   `\,`) (`IcsReaderTest`).
9. Grammar and limits end in `StreamRejectedException`; a value that breaks
   a rule of the model (§5, the events of a calendar) in
   `InvalidValueException`. Nothing of a refused stream is returned
   ([ADR-003](../adr/ADR-003-reading-and-writing-icalendar-streams.md)).

## 4. Sources and stores

1. `EventSource::events(Period)` returns the events that may have
   occurrences in the window: recurring events whose rule reaches it, their
   overrides, and single events that meet it.
2. `EventStore::save(Event)` replaces the event with the same UID and
   recurrence id; `remove(uid)` takes out a recurring event with its
   overrides, and `remove(uid, recurrenceId)` one override.
3. The package implements neither; adapters for providers and databases do,
   in packages of their own ([ADR-001](../adr/ADR-001-a-calendar-core-on-ext-date.md)).

## 5. Recurrence

1. `RecurrenceRule` MUST refuse what RFC 5545 §3.3.10 forbids: COUNT with
   UNTIL, INTERVAL or COUNT below 1, values out of their ranges, an ordinal
   BYDAY outside MONTHLY and YEARLY or with BYWEEKNO, BYMONTHDAY with
   WEEKLY, BYYEARDAY with DAILY, WEEKLY or MONTHLY, BYWEEKNO outside
   YEARLY, BYSETPOS without another BYxxx part, an unknown or repeated rule
   part; BYSECOND=60 is refused as a leap second (`RecurrenceRuleTest`).
2. Parts the rule leaves out MUST take their value from DTSTART as
   §3.3.10 says; BYxxx parts expand or limit as its table says; BYSETPOS
   picks from each period's list; a value of BYHOUR, BYMINUTE or BYSECOND at
   the frequency's level that the interval cannot reach from DTSTART is
   dropped (`DateutilTest`, `WalkerTest`).
3. A week of BYWEEKNO MUST belong to the year that holds at least four of
   its days, counted from WKST; negative numbers count from the end of that
   week-year (`WalkerTest`).
4. The recurrence set MUST be DTSTART, the instances of RRULE, and RDATE,
   less EXDATE; DTSTART is always the first instance and COUNT counts it;
   EXDATE does not change what COUNT counts (`Rfc5545ExamplesTest`,
   `ExpanderTest`).
5. The walk MUST run on the wall clock of the event's zone. An instance the
   rule gives inside a gap MUST be ignored and not counted; DTSTART and
   RDATE inside a gap are read on the offset before it; a wall time inside
   an overlap is its first instant (`ExpanderTest`).
6. UNTIL bounds the instant for a time with a zone, the wall clock for a
   floating time and the local date for a date; on an all-day event it
   bounds the dates themselves, whatever zone they are read on; the
   instance on the bound is the last (`ExpanderTest`).
7. An instance MUST last the exact time from DTSTART to DTEND, or the days
   of DURATION on the wall clock plus its time; an all-day event without
   either lasts a day, a timed one no time (`ExpanderTest`).
8. An override replaces the instance its recurrence id names and keeps its
   own start and length; an override without its recurring event stands
   alone; an override does not recur (`ExpanderTest`).
9. An occurrence is in the window when it shares time with it; an instance
   of no length when it falls inside it; a window of no length takes the
   instances it falls inside (`ExpanderTest`).
10. An expansion MUST stop with `ExpansionLimitException` past `maxSteps`
    steps or `maxOccurrences` occurrences, and the steps of a period MUST be
    counted before its times are held in memory; without COUNT the walk starts
    at the period before the window ([ADR-002](../adr/ADR-002-recurrence-on-the-wall-clock.md),
    `ExpanderTest`, `WalkerTest`).

## 6. Time zones

1. A TZID that names an IANA zone, in any case, MUST be read on the
   database of ext-date; any other TZID on the VTIMEZONE that defines it; a
   TZID neither known nor defined MUST be refused, and so MUST one that an
   event names and the stream defines in two different ways (`IcsReaderTest`,
   `TimeZoneTest`).
2. A VTIMEZONE becomes the transitions of its observances: DTSTART, the
   instances of RRULE and RDATE, each a local time on TZOFFSETFROM, put
   TZOFFSETTO in force; a rule without COUNT is walked from 1900 to the end
   of 2199. The rules of one stream share `maxSteps`; each transition costs
   twenty steps besides its walk, because the zone keeps it (`IcsReaderTest`).
3. Floating times and dates are read on the zone the caller names when
   expanding, UTC by default (`ExpanderTest`, `MomentTest`)
   ([ADR-005](../adr/ADR-005-time-zones.md)).

## 7. Writing a stream

1. The writer MUST emit VERSION:2.0, PRODID and CALSCALE:GREGORIAN, a
   VTIMEZONE for every zone with rules the events use, and each event with
   UID and DTSTAMP. Two zones with one id MUST get a TZID each. A zone that
   PHP does not know MUST be described for every year it knows when a rule
   without UNTIL uses it, and a zone else for the years of its use and ten
   more (`IcsWriterTest`).
2. A time MUST carry VALUE=DATE, a TZID or Z; UNTIL is written as a date when
   DTSTART is one, and in UTC when DTSTART has a zone; RDATE and EXDATE are grouped by form and zone
   (`IcsWriterTest`).
3. Text MUST be escaped, parameters with `;`, `:` or `,` quoted, lines
   folded at 75 octets without splitting a UTF-8 character, and ended in
   CRLF (`IcsWriterTest`). What reaches the writer is UTF-8: an event's
   UID, SUMMARY, DESCRIPTION and LOCATION, a calendar's PRODID and the TZID
   of a defined zone MUST be refused when they are not (`EventTest`,
   `TimeZoneTest`).
4. What the writer emits, the reader MUST read back to the same
   occurrences, within the limits of §10 (`IcsWriterTest`).
5. With `CalendarLimits` the writer MUST stop past `maxBytes` and
   `maxLineBytes`, with 4901 and 4904; without them it has no limit
   (`IcsWriterTest`).

## 8. Availability

1. An occurrence is busy when its event is opaque and not cancelled and it
   lasts longer than an instant (`EventTest`, `AvailabilityTest`).
2. Busy time within the window MUST be merged when it overlaps or touches;
   free time is the rest of the window; slots lie on the grid of the
   window's start and inside free time; conflicts pair the busy occurrences
   that share time (`AvailabilityTest`)
   ([ADR-004](../adr/ADR-004-free-busy-slots-and-conflicts.md)).

## 9. Errors

Codes come from block 4900–4999, prefix CAL, registered in kariricode/exception
^3.0 ([ADR-006](../adr/ADR-006-exceptions-and-the-cal-code-block.md),
`CodeBlockRegistryTest`, `ExceptionTest`). Each code MUST have one final
class whose private constructor fixes it, on the kariricode/exception base of
its family, and each rule one named constructor in a fixed text
([ADR-007](../adr/ADR-007-one-class-per-failure.md), `ExceptionShapeTest`,
`NamedConstructorsTest`):

| Codes | Interface | Exceptions (family) |
|---|---|---|
| 4900–4913 | `StreamRejectedException` | `EmptyStreamException`, `StreamTooLargeException`, `InvalidEncodingException`, `MalformedLineException`, `LineTooLongException`, `UnbalancedComponentException`, `TooManyComponentsException`, `NestingTooDeepException`, `MissingPropertyException`, `DuplicatePropertyException`, `InvalidPropertyValueException`, `UnsupportedVersionException`, `UnsupportedFeatureException`, `NotACalendarException` (Protocol) |
| 4920, 4940–4942, 4960 | `InvalidValueException` | `InvalidRuleException`, `InvalidPeriodException`, `UnknownTimeZoneException`, `InvalidEventException`, `InvalidRequestException` (Validation) |
| 4921 | — | `ExpansionLimitException` (ResourceExhausted) |
| 4980 | — | `CalendarConfigurationException` (Configuration) |

A message MUST name the rule, the limits of the package, the number of a
content line and the names RFC 5545 gives properties, components and rule
parts, and MUST NOT repeat a value the stream or the caller gave
(Specification E-047): what varies is typed data on the failure, and a
refusal the reader turns into another is its previous exception.

## 10. Known limits

- No iTIP or iMIP: METHOD, ATTENDEE and ORGANIZER are left aside
  ([ADR-001](../adr/ADR-001-a-calendar-core-on-ext-date.md)).
- VTODO, VJOURNAL, VFREEBUSY and VALARM are not modelled.
- RDATE of type PERIOD, EXRULE and RECURRENCE-ID with RANGE are refused.
- RSCALE and SKIP (RFC 7529) are not read; the calendar is Gregorian.
- Leap seconds are not expanded (BYSECOND=60 is refused).
- Properties the model has no place for do not survive a read and a write.
- A VTIMEZONE observance without COUNT is followed to 2199, and the last offset
  holds after it for a zone that only the stream defines.
- The writer has no limits unless it is given some: a text longer than
  `maxLineBytes` is written then, and a reader with that limit refuses it.
- `CalendarLimits` counts bytes, components and steps, not memory or seconds.

## 11. Conformance

`composer check` runs the gates of §29.1; the measured results of the
release are in [QD-V4110-COMPLIANCE](../quality/QD-V4110-COMPLIANCE.md).
