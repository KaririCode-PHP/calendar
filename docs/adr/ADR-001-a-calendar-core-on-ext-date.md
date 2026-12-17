# ADR-001 — A Calendar Core on ext-date, with Providers as Contracts

**Status:** Accepted
**Date:** 2026-12-17

## Context

Applications of the ecosystem need the same calendar work again and again:
read an invitation or a feed, show what happens this week, find a free
hour, refuse a double booking, send an `.ics` back. The hard part is not
the storage of events but their meaning: a recurrence rule, a time zone
that changes its offset twice a year, a stream written by Outlook, Google
or Apple with habits of its own. Providers differ in transport — the Google
Calendar API, Microsoft Graph, CalDAV, a database — but they all speak
RFC 5545 in the end, or can be mapped to it. PHP has a time zone database
in ext-date; the libraries that read iCalendar in PHP bring their own
models, their own exceptions and leniencies that read a stream wrongly
rather than refuse it.

## Decision

- The package is the RFC 5545 core: events (`Event`, `Moment`,
  `RecurrenceRule`, `Duration`), their expansion into occurrences
  (`Expander`), the reading and writing of `.ics` streams (`IcsReader`,
  `IcsWriter`), and free/busy over occurrences (`Availability`).
- Time zones come from ext-date and the IANA database it ships with
  (ADR-005); recurrence is the package's own (ADR-002). There is no
  runtime dependency outside the ecosystem but PSR-20, for the stamp the
  writer puts on events: `kariricode/exception` for the families and the
  CAL block (ADR-006), `kariricode/contract` for the container provider,
  `psr/clock`.
- Providers stay outside: `EventSource` (the events that may occur in a
  window) and `EventStore` (save and remove) are the contracts adapters
  implement in packages of their own — Google Calendar, Microsoft Graph,
  CalDAV, a database. They hand `Event` values to the core, which expands
  them the same way whatever their origin.
- iTIP and iMIP (invitations, replies, `METHOD`, attendees) are not part of
  1.0: the core reads and writes the events, an application on top decides
  what a REQUEST or a REPLY means for it.

## Consequences

- An application expands a Google calendar, an Outlook invite and a row of
  its database with one engine and gets the same answer for the same rule.
- The package's correctness rests on two oracles it can test against: the
  examples of RFC 5545 and python-dateutil, the reference most iCalendar
  code relies on (ADR-002).
- Adapters need no knowledge of recurrence or zones: they map fields.
- ATTENDEE, ORGANIZER, VALARM, VTODO and VJOURNAL are read for structure
  and left aside; an application that needs them reads the stream itself
  or waits for a package that models them.

## Alternatives Considered

- **Wrap sabre/vobject.** Mature and widely used, but it brings its own
  object model and exceptions, resolves unknown time zones to a default
  instead of refusing them, and would put a third-party library at the
  centre of the ecosystem's calendar.
- **One package per provider, each with its own recurrence.** Every
  provider would answer the same rule differently.
- **Model iTIP in 1.0.** Scheduling semantics (sequence numbers, partstat,
  delegation) are a product decision of the application; they can come in
  a package of their own once an application needs them.

## References

- RFC 5545, Internet Calendaring and Scheduling Core Object Specification.
- RFC 5546 (iTIP) and RFC 6047 (iMIP), left out of 1.0.
- PSR-20, Clock.
- KaririCode Specification 4.6.0, §31.
