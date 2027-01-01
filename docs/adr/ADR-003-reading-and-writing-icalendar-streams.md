# ADR-003 — Reading and Writing iCalendar Streams

**Status:** Accepted
**Date:** 2026-12-17

## Context

An `.ics` stream is input from outside: a feed URL, an e-mail attachment,
an upload. Writers differ — Google writes IANA time zones and VTIMEZONE,
Outlook writes Windows zone names defined only in VTIMEZONE, some tools
leave out `VALUE=DATE` or end lines in LF — and a lenient reader that
guesses reads some streams wrongly without saying so. A stream can also be
built to exhaust a reader: a huge size, a line folded a million times,
deep nesting, thousands of components.

## Decision

- The reader refuses what it cannot read correctly and accepts what it
  does not need: it requires VERSION:2.0, CALSCALE GREGORIAN when present,
  UID and DTSTART in each VEVENT, and a VTIMEZONE (or an IANA name) for
  every TZID; it does not require PRODID or DTSTAMP, which carry no
  meaning for the expansion.
- Limits come first (`CalendarLimits`): at most `maxBytes` (4 MiB), UTF-8
  without NUL, no unfolded line over `maxLineBytes` (256 KiB), at most
  `maxComponents` (20 000) components nested no deeper than `maxDepth`
  (8). The stream is unfolded in linear time and parsed by the grammar of
  §3.1, with parameter values quoted or plain and RFC 6868 carets decoded.
- The stream holds one VCALENDAR. VTODO, VJOURNAL, VFREEBUSY, VALARM and
  X- components are parsed for structure and left aside; so are the
  properties the model has no place for (ATTENDEE, ORGANIZER, CATEGORIES,
  X- properties).
- Refused, never ignored: EXRULE (deprecated by RFC 5545), RDATE of type
  PERIOD, RECURRENCE-ID with RANGE, a second RRULE, a property that may
  appear once appearing twice, DTEND with DURATION, a value that does not
  parse. Grammar and limits end in `StreamRejectedException`; values that
  break a rule of the model in `InvalidValueException` (ADR-006).
- Read leniently, because the reading is unambiguous: line ends in LF or
  CR, a byte order mark, blank lines, DATE values without `VALUE=DATE`,
  names in any case, a floating or date UNTIL on a zoned DTSTART
  (ADR-002), an EXDATE date on a timed event (every instance of that date).
- The writer emits VERSION:2.0, the calendar's PRODID and
  CALSCALE:GREGORIAN, a VTIMEZONE for every zone with rules the events use
  (ADR-005), and the events with UID and DTSTAMP (the event's stamp, or now
  by the PSR-20 clock given). Times carry `VALUE=DATE`, `TZID` or `Z`;
  UNTIL is written in UTC when DTSTART has a zone; RDATE and EXDATE are
  grouped by form and zone; text is escaped and lines fold at 75 octets
  without splitting a UTF-8 character; lines end in CRLF.

## Amendment — line by line, lower defaults and a bounded writer (3.0.0, 2027-01-01)

- The reader takes the content lines one by one and keeps only the components and
  properties that the package reads. The others are checked as before. An ordinary
  export takes five times its size instead of twenty, and the worst stream found 50
  times instead of 170. With several faults in one stream, the first in the order of
  the text is the one reported.
- `maxBytes` is 1 MiB instead of 4, and `maxSteps` 500 000 instead of 2 000 000, so
  that a stream of a stranger fits in PHP's default `memory_limit` and ends in
  seconds. It refuses calendars that 2.x read, so it came with a major version.
- `IcsWriter` takes `CalendarLimits` and stops at `maxBytes` and `maxLineBytes`. It has
  none by default: what an application exports is its own. The service provider
  therefore gives its limits to the reader and not to the writer.
- UNTIL is written as a date when DTSTART is one (RFC 5545 §3.3.10). Written in UTC,
  a late time west of UTC gave one more day to whoever read it.

## Consequences

- A stream that is read is read entirely or not at all; nothing of a
  rejected stream reaches the application.
- What the writer emits, the reader reads back to the same occurrences,
  and a second round changes nothing (`IcsWriterTest`).
- Exports of Google Calendar, Outlook and Apple Calendar are read in the
  tests from fixtures of their shape (`tests/Fixture/Ics`).
- Properties left aside do not survive a read and a write; an application
  that must keep them works on the stream itself.

## Alternatives Considered

- **Read everything into a generic tree.** Faithful round trips, but every
  caller then interprets RFC 5545 again.
- **Skip what fails and keep the rest.** A calendar missing an event, or
  an event on the wrong day, is worse than an error the application can
  report.
- **Require PRODID and DTSTAMP.** RFC 5545 makes them required, but a
  stream without them is still read without doubt.

## References

- RFC 5545, §3.1, §3.3, §3.4, §3.6, §3.7, §3.8.
- RFC 6868, Parameter Value Encoding in iCalendar and vCard.
- RFC 7986, New Properties for iCalendar, left out.
- OWASP ASVS 5.0, V2.2.1, V5.2.1, V15.2.2.
