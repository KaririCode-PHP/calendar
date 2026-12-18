# QD-V480-COMPLIANCE: kariricode/calendar

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `451876898606883cc5b3d77daad8dd5bfd6b5561`
(2026-12-18), [run 50222920336](https://github.com/KaririCode-PHP/calendar/actions/runs/50222920336), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 2.0.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 98 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 372 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 71 file(s) in 175 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `kcode perf:cachegrind` | the declared benchmarks against their baseline | none declared: the README states no performance number, and the component is not on the request path: an application reads, expands and writes calendars on an import, a sync or a schedule, not on every request it serves (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes, none skipped; failOn* set | 1160 tests, 157448 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 27 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 13 examples: 13 passed, 0 failed, 0 illustrative not run. | pass |
| SBOM | `composer sbom` | a CycloneDX 1.5 document | 114 components (3 runtime, 0 development, 112 toolchain), 0 unresolved requirements | pass |

PHPStan and Psalm run without a baseline, and the complexity baseline
(`tools/complexity-baseline.json`) and the `perf:audit` baseline are empty.
Every line of `src/` is covered by the tests that name its class, with no
`@codeCoverageIgnore`: branches the rules make unreachable were removed
rather than ignored. Mutation testing runs over the unit suite, each
mutant against the tests that name its class. The mutants that survive
change nothing a caller can observe, and each kind is named here so that a
new one stands out: the cost of a walk the budget already bounds (one more
period, move or search than needed, in `Bound`, `Length::bound()`, `Plan`,
`Stepper`, `Walker` and `ZoneReader`); conditions that valid values never
meet (an ordinal, a month day or a BYSETPOS of zero, a transition with the
same offset on both sides); casts and re-indexing of values that already
have their type; the instant of an excluded date, whose whole day is
excluded anyway; the key of `Calendar`, one-to-one whatever the order of
its parts; the offset field of a named zone, which reads its offsets from
the database; the year formula of `Civil`, whose bounds have slack
(`WalkerTest` checks every day of a 400-year cycle against PHP); and the
search of a defined zone, which finds the same offset however it splits
the list. `WalkerTest` pins the cost of each kind of walk, so a change to
what the budget counts fails a test.

## The documents

| Document | Edition | Checked by |
|---|---|---|
| RFC 5545 §3.1, content lines | September 2009 | `IcsReaderTest`, `IcsWriterTest` |
| RFC 5545 §3.3, value types | same | `MomentTest`, `DurationAndPeriodTest`, `RecurrenceRuleTest`, `IcsReaderTest` |
| RFC 5545 §3.3.10, recurrence rules | same | `RecurrenceRuleTest`, `WalkerTest`, `DateutilTest` (python-dateutil 2.9.0.post0, 320 rules) |
| RFC 5545 §3.8.5.3, the examples | same | `Rfc5545ExamplesTest` (every example, 42 rules) |
| RFC 5545 §3.6.1, §3.6.5, VEVENT and VTIMEZONE | same | `IcsReaderTest`, `ExpanderTest`, `TimeZoneTest` |
| RFC 6868, parameter value encoding | February 2013 | `IcsReaderTest`, `IcsWriterTest` |

## Reproduction

```bash
composer install && kcode init
composer check
kcode --no-docker spec:check
kcode --no-docker docs:examples:run
composer security && composer sbom
```

CI repeats every row above on each push to `main` and on pull requests,
and runs the suites on PHP 8.5 with the lowest dependencies.

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.
- Interoperability with the calendars themselves — importing what the
  writer emits into Google Calendar, Outlook and Apple Calendar — was not
  run; the reader is tested on exports in their shape.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
