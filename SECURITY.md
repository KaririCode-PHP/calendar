# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 2.x | yes |
| 1.x | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/calendar/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

A calendar stream comes from outside the application: a subscribed feed,
an invitation attached to an e-mail, a file a user uploads, the response of
a provider's API. Whoever writes it controls every byte, including the
recurrence rules, whose cost the reader pays when it expands them. The
package defends these things:

| Threat | Defence |
|---|---|
| A stream too large to hold | refused before it is split, past `maxBytes` (CAL_4901) |
| A line folded without end, or one huge line | unfolded in linear time; refused past `maxLineBytes` (CAL_4904) |
| Thousands of components, or nesting without end | refused past `maxComponents` and `maxDepth` (CAL_4906, CAL_4907) |
| Bytes that are not UTF-8, NUL bytes, control characters | refused (CAL_4902, CAL_4903) |
| A rule that expands without end: `FREQ=SECONDLY` over years, a rule no day satisfies, an interval no hour reaches | every expansion walks within `maxSteps` and returns at most `maxOccurrences`, across all the events of a call (CAL_4921) |
| A VTIMEZONE built to walk forever | its rules walk on the same budget, from 1900 to 2199 at most (CAL_4921) |
| A value read two ways — a date read as a time, an unknown zone read as UTC, an excluded date ignored | refused rather than guessed: VALUE must agree with the text, a TZID must be known or defined, a property that may appear once appears once (CAL_4908–CAL_4910, CAL_4941) |
| Text that breaks the stream when written back: new lines, separators, control characters, bytes that are not UTF-8 | escaped as TEXT, quoted as parameters, control characters dropped, lines folded without splitting a character; text that is not UTF-8 refused when the event, the calendar or the zone is built (CAL_4941, CAL_4942) |

What remains: the limits count bytes, components and steps, not memory or
seconds. Within the defaults, one stream can need several hundred megabytes and
one call can run for about half a minute, and when the memory runs out, PHP ends
the process without an exception. The README gives values for files of strangers
([Resource limits](README.md#resource-limits)). Writing has no limits.

Since 2.2.0 `maxSteps` counts more of the work of a rule, so it can refuse a
calendar that 2.1.1 accepted ([Compatibility](README.md#compatibility)).

Out of scope, by design:

- Fetching: the package reads strings; download feeds with a size limit,
  a time-out and only from addresses you allow (server-side request
  forgery is the application's to prevent).
- Who may see a calendar: authorization belongs to the application.
- Rendering: SUMMARY, DESCRIPTION and LOCATION are the sender's text;
  encode them for the page, the e-mail or the terminal that shows them.
- iTIP: the package does not act on METHOD, ATTENDEE or ORGANIZER; an
  application that does must decide whom it trusts to change an event.

## ASVS 5.0 requirement map

The target is level 1; ASVS verifies applications, so each row names what
the package does and what stays with the application. The requirement text
is summarized here; the authoritative wording is in
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V2.2.1 input is validated against its expected structure and limits | 1 | streams by the grammar of RFC 5545; rules, events, periods, durations and zones by their rules, in their constructors | validate what it adds around a calendar | `IcsReaderTest`, `RecurrenceRuleTest`, `EventTest` |
| V5.2.1 files are accepted only at a size the application can process | 1 | `maxBytes`, `maxLineBytes`, `maxComponents`, `maxDepth` | limit the upload or the download before the bytes reach the reader; choose `maxBytes` for the `memory_limit` of the process | `IcsReaderTest`, `CalendarLimitsTest` |
| V15.1.3 resource-demanding functionality is documented with its defences | 2 | the expansion, the reading of VTIMEZONE, slots and conflicts, with their limits ([ADR-002](docs/adr/ADR-002-recurrence-on-the-wall-clock.md), [ADR-003](docs/adr/ADR-003-reading-and-writing-icalendar-streams.md)) | document the endpoints that call them | this file, README "Resource limits" |
| V15.2.2 defences against loss of availability from such functionality | 2 | a budget of steps and of occurrences per call, shared by every rule it walks | lower the limits for untrusted calendars; time out the request | `ExpanderTest`, `WalkerTest`, `AvailabilityTest` |
| V16.5.1 a generic message on errors the consumer sees | 2 | codes and messages for developers that name the rule, never a value of the stream or of the caller; the value is typed data on the exception (ADR-007) | show the user a message of your own; log the exception | `NamedConstructorsTest`, `ExceptionShapeTest` |

## Supply chain

- Runtime dependencies: `kariricode/exception`, `kariricode/contract` and
  `psr/clock`; ext-mbstring; ext-date and its time zone database.
- `composer.lock` is committed. `composer security` validates the manifest,
  audits the runtime lock and the toolchain lock (`.kcode/composer.lock`)
  for advisories, scans the tree for secrets and runs the tests of the
  refusals above, `kcode test --group=fail-closed`.
- `composer sbom` writes a CycloneDX document; CI keeps it as a build
  artifact.
- CI installs kcode with a verified checksum, pins every action by its full
  commit SHA, and runs the dependency review on pull requests.
- Release tags are created and signed by the maintainer (Specification 4.11.0
  §32.2).
