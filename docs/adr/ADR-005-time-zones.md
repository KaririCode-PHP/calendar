# ADR-005 — Time Zones: the IANA Database First, VTIMEZONE Otherwise

**Status:** Accepted
**Date:** 2026-12-17

## Context

A recurring event is defined on a wall clock in a zone, and the zone's
offset changes. RFC 5545 asks a stream to describe every zone it names in
a VTIMEZONE; in practice Google and Apple name IANA zones and describe
them, sometimes only for a few years, and Outlook names Windows zones
("Eastern Standard Time") that exist only in its VTIMEZONE, with rules that
start in 1601. Floating times and dates belong to no zone until someone
reads them. The writer, in turn, must describe the zones it names for
readers that know no database.

## Decision

- `TimeZone` has five kinds: UTC, floating, a fixed offset, an IANA zone
  by name (matched without regard to case, read on ext-date's database),
  and a zone a stream defines, kept as its list of transitions.
- A TZID that names an IANA zone is read on the database even when the
  stream describes it: the database keeps the zone's whole history and its
  future rules. Any other TZID is read on the VTIMEZONE that defines it; a
  TZID neither known nor defined is refused (CAL_4941).
- A VTIMEZONE becomes transitions: each STANDARD or DAYLIGHT observance
  starts at DTSTART (a local time on TZOFFSETFROM), again at each instance
  of its RRULE and at each RDATE, and puts TZOFFSETTO in force. A rule
  without COUNT is walked from 1900 (or its DTSTART) to the end of 2199,
  on the recurrence engine and its budget (ADR-002); the last offset holds
  after.
- A wall time in a gap has no instant and one in an overlap has the first
  of its two (§3.3.5). Floating times and dates are read on the zone the
  caller names when expanding, UTC by default.
- The writer describes each zone with rules in VTIMEZONE by its
  transitions from the first year the calendar uses it to ten years after
  the last: STANDARD and DAYLIGHT observances with DTSTART and RDATE, or
  one STANDARD observance when the zone does not change in those years.

## Amendment — one TZID, one zone (3.0.0, 2027-01-01)

- A stream that defines a TZID in two different ways is refused (CAL_4910) when an
  event names it. Until 2.2.0 the last definition counted, and the events that meant
  the other one were at another time. The same definition may be repeated, and one of
  an IANA name is not read at all.
- The writer gives the second of two zones with one id a name of its own, such as
  `Customized Time Zone (2)`. Until 2.2.0 it wrote the first, and the events of the
  second moved.
- A zone that only a stream defines is written with every transition it knows when a
  rule without UNTIL uses it. The year of an UNTIL counts as a year of use.

## Consequences

- An Outlook invitation is read on its own definition, with no table of
  Windows zone names to keep up to date.
- A Google or Apple export that describes only a few years is still read
  correctly in later years.
- A stream whose VTIMEZONE contradicts the IANA zone of the same name is
  read on the database; this is the reading of calendar applications too.
- A recurring event written with a zone keeps the right offsets in readers
  without a database for ten years past its last use; readers with one
  ignore the description.
- `DateTimeImmutable` values the package returns are on the IANA zone, or
  on a fixed offset for zones PHP cannot name.

## Alternatives Considered

- **Always trust VTIMEZONE.** RFC-literal, but many descriptions stop
  after a few years and some are wrong; a feed would drift by an hour.
- **Map Windows names to IANA zones (as sabre/vobject does).** A table to
  maintain, and still a guess for names it does not list.
- **Write VTIMEZONE with yearly RRULEs.** Compact, but a zone whose rule
  changed in the window cannot be written that way exactly; RDATE lists are
  exact for the years written.

## References

- RFC 5545, §3.2.19 (TZID), §3.3.5, §3.6.5 (VTIMEZONE), §3.8.3.
- RFC 7809, Calendaring Extensions to WebDAV: Time Zones by Reference.
- IANA Time Zone Database, as shipped in ext-date.
