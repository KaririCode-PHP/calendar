# ADR-004 — Free/Busy, Slots and Conflicts

**Status:** Accepted
**Date:** 2026-12-17

## Context

Once events are expanded, applications ask three questions: when is this
person busy, where can a meeting of an hour fit, and which bookings
overlap. RFC 5545 defines what counts as busy for VFREEBUSY (§3.6.4) and
the properties that make an event take no time (TRANSP, STATUS), but not
the questions themselves. The answers must agree with what the calendar
applications people use show.

## Decision

- An occurrence is busy when its event is opaque and not cancelled and it
  lasts longer than an instant (`Occurrence::isBusy()`). A tentative event
  is busy; a transparent one (an all-day holiday, a reminder) is not.
- Periods are half-open: a meeting from 9:00 to 10:00 and one from 10:00
  to 11:00 neither overlap nor conflict, and busy time that touches merges
  into one period. An instant lies inside a period when it falls on or
  after the start and before the end.
- `busy()` clips busy time to the window and merges it; `free()` is the
  rest of the window; `slots()` lists the periods of a given length, on a
  grid from the window's start with a step (the length by default), that
  fit in the free time; `conflicts()` pairs the busy occurrences that
  share time, with the time they share.
- Each answer sorts once (O(n log n)); `conflicts()` adds one step per pair
  it finds. `slots()` and `conflicts()` return at most `maxOccurrences`
  items, as an expansion does, and stop with an `ExpansionLimitException`
  past it.
- Results are on the clock of the window's start, the zone the caller
  asked in.

## Consequences

- The free/busy view of a calendar matches what Google Calendar and
  Outlook show for the same events.
- Working hours, buffers between meetings and the availability of several
  people are compositions of these answers: a window per working day, a
  slot length that includes the buffer, the busy time of several
  calendars passed together.
- VFREEBUSY components are neither read nor written in 1.0.

## Alternatives Considered

- **Closed periods.** Back-to-back meetings would conflict.
- **Count tentative events as free.** Calendar applications show them as
  busy; a scheduler that books over them surprises people.
- **A scheduling assistant with working hours and preferences.** Policy
  belongs to the application; the package gives the primitives.

## References

- RFC 5545, §3.2.9 (FBTYPE), §3.6.4 (VFREEBUSY), §3.8.2.7 (TRANSP),
  §3.8.1.11 (STATUS).
