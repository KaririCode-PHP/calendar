# ADR-007 — One Final Class per Failure

**Status:** Accepted; amends ADR-006 (the block, the families and the codes stay)
**Date:** 2026-12-18

## Context

ADR-006 put the 21 codes of block 4900–4999 on four exceptions:
`StreamRejectedException` served the 14 codes of a stream the reader
cannot read, `InvalidValueException` the five of a value out of its rules,
and every constructor took the code. Nine named constructors carried part
of their message as text — `invalidRule($reason)`, `invalidPeriod($reason)`,
`invalidEvent($reason)`, `invalidRequest($reason)`, `malformedLine($line,
$rule)`, `unbalanced($line, $rule)`, `invalidValue($property, $reason)`,
`unsupported($feature)` and `invalidSetting($setting, $rule)` — and 61
throw sites wrote that text, many with a value of the stream or of the
caller inside it: a date, a UID, a TZID, a rule part as written.

KaririCode Specification 4.8.1 §8.4 asks for one final class per failure
whose private constructor fixes its code (E-073), one named constructor per
rule with no parameter that carries the text of the message (E-074), and
messages that name the rule, never a value the caller or a stream gave
(E-047).

## Decision

- Each `CalendarCode` case has one final class whose private constructor
  fixes it: 19 new classes for the codes of `StreamRejectedException` and
  `InvalidValueException`, beside `ExpansionLimitException` and
  `CalendarConfigurationException`, which had one code each and no longer
  take it in their constructor.
- Each rule has a named constructor in a fixed text: 84 in all, such as
  `MalformedLineException::colonExpected($line, $column)`,
  `InvalidRuleException::countWithUntil()`,
  `InvalidPeriodException::notADate()`,
  `UnknownTimeZoneException::transitionsOutOfOrder($timeZone)` and
  `InvalidEventException::sharedUid($uid)`.
- A message names the rule, the limits of the package, the number of a
  content line and the names RFC 5545 gives properties, components and
  rule parts. What varies is typed data on the failure: `$contentLine`,
  `$column`, `$limit`, `$name`, `$property`, `$component`, `$version`,
  `$scale`, `$part`, `$low`, `$high`, `$position`, `$timeZone`, `$offset`,
  `$uid`, `$setting`, `$maximum`. A value that is not UTF-8 is not kept.
- A refusal that a reader turns into another keeps it as the previous
  exception: `InvalidPropertyValueException::notDuration()` and
  `notMomentText()`, `InvalidRuleException::untilNotMoment()`.
- `StreamRejectedException` and `InvalidValueException` stay as
  interfaces of `CalendarException`, so a `catch` of them keeps working.

## Consequences

- `catch` of the names of 1.x keeps working; the named constructors of 1.x
  do not. The README maps each code to its class and its named
  constructors.
- Four texts that joined two rules now are two rules each: the encoding
  (`notUtf8()`, `holdsNul()`), a rule part repeated or unknown
  (`repeatedPart()`, `unknownPart()`), a time zone the stream defines
  (`definedOffsetOutOfRange()`, `transitionsOutOfOrder()`) and two events
  with one UID (`sharedUid()`, `sharedRecurrence()`). An INTERVAL or a
  COUNT out of range names its range, as the other rule parts do.
- A log keeps the code and the rule; the value that broke it is on the
  exception for whoever handles it, not in the text an edge may show.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the shared classes and a constructor per code | a class fixes one code (E-073) |
| One class per rule | the code names the failure; its rules share its code and its data |
| Quote the rejected value in the message | the message would repeat what the caller or the stream gave (E-047) |

## References

- KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074.
- ADR-006 (the block, the families and the codes).
