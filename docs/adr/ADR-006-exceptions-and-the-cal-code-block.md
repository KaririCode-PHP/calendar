# ADR-006 — Exceptions and the CAL Code Block

**Status:** Accepted; the block, the families and the codes stay; the classes and their named constructors amended by ADR-007 (one final class per failure, 2.0.0)
**Date:** 2026-12-17

## Context

A calendar fails in different ways that call for different answers: a
stream that is not iCalendar (tell the sender), an event or a rule that
breaks RFC 5545 (fix the data), an expansion too large (narrow the
window), a setting out of range (fix the deployment). kariricode/exception
classifies failures by family and gives each package a block of codes,
recorded in its `CODE-BLOCKS.md`.

## Decision

- The package claims block 4900–4999 under the prefix CAL, registered in
  `CODE-BLOCKS.md` of kariricode/exception 2.1.14: 4900–4919 for an
  iCalendar stream the reader cannot read, 4920–4939 for a recurrence rule
  and its expansion, 4940–4959 for an event, a period or a time zone,
  4960–4979 for free/busy and scheduling, 4980–4999 for a setting. A code
  is never renumbered or reused.
- `CalendarCode` is the code table; every exception implements
  `CalendarException` and extends the base of its family:
  - `StreamRejectedException` (Protocol): a stream out of the grammar, the
    limits or the model;
  - `InvalidValueException` (Validation): a rule, a period, a time zone, an
    event or a scheduling request that breaks a rule;
  - `ExpansionLimitException` (ResourceExhausted): an expansion past its
    budget of steps or occurrences;
  - `CalendarConfigurationException` (Configuration): a limit out of its
    range.
- Exceptions are built only by their named constructors; the constructors
  are private. A message names the rule that failed; a value taken from
  the stream is quoted and escaped by the base exception.

## Consequences

- An application catches `CalendarException` around a read or an
  expansion and reports one error; the log holds the code and the rule.
- Families let an HTTP edge answer as kariricode/exception sets: 400 for a
  stream that cannot be read, 422 for a value that breaks a rule, 429 for
  an expansion past its budget and 500 for a setting, logged.
- The reader throws two kinds: `StreamRejectedException` for the stream,
  `InvalidValueException` for what it holds.

## Alternatives Considered

- **One exception for every failure.** Simple to catch, impossible to act
  on.
- **An exception per code.** Twenty-one classes to catch for no gain over
  the code.
- **Return error values instead of throwing.** Every caller would have to
  check, and a forgotten check expands a calendar that was never read.

## References

- kariricode/exception 2.1.14, `CODE-BLOCKS.md`.
- KaririCode Specification 4.6.0, E-044 and E-047.
- OWASP ASVS 5.0 V16.5.1.
