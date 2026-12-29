# QD-V4110-COMPLIANCE: kariricode/calendar

Quality record of version 2.2.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`24204a53b`](https://github.com/KaririCode-PHP/calendar/commit/24204a53ba0a22a142b273d72355e95361b3d7c4),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 98 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 371 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 71 files, 0 findings, 0 accepted | pass |
| Instruction counts | `kcode perf:cachegrind` | required on the request path or with a stated performance number (§13.4) | none declared: the README states no performance number, and an application reads, expands and writes calendars on an import, a sync or a schedule, not on every request (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 1,183 tests, 157,480 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (1,401 of 1,401), domain 100.00% (1,133 of 1,133); branches: 99.12% (1,464 of 1,477), domain 99.32% (1,315 of 1,324); counted on a copy of `src/` in which the 62 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist (a lower bound: 6 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 3,013 mutants, 29 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 35 tests, 536 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 181 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 0 illustrative | pass |

## Reproduction

[CI run 52429776983](https://github.com/KaririCode-PHP/calendar/actions/runs/52429776983) ran every check above except coverage,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`e5e862c29dd1b91bf2e28d4a28fe8efd1eee1d24`. The reviewer is an AI agent (Claude) that wrote
one of the changes, the last correction of the code (commit `e5e862c29`; the coordinating agent read
it line by line before it went in), and the wording of the corrections it asked for, and none of the
others. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier reviewer read every change since 2.1.1, the whole README, SECURITY.md, SPEC-001, ADR-002, ADR-003 and ADR-005 and the 2.2.0 section of the changelog against the code, and their corrections are in. This review read every text that changed since then and tried its statements. Its own corrections say plainly that `maxSteps` can refuse a calendar that 2.1.1 accepted and which rules take more steps, name this exception to Specification §32.3 in the README and in ADR-002, and give the memory and the time that this commit takes within the default limits. |
| G3: a manual review for P0 issues | Accepted, no P0 | The reason of the earlier refusal is gone: a rule, also one of a time zone, pays its steps before the times of a period are built, and the calendars behind that refusal are refused or answered within 31 MB and four seconds. This review compared 2.1.1 with this commit: 12,310 random and damaged streams and 5,664 random rules gave the same occurrences, or both versions refused them (one of the rules for another limit); one more rule, which picks 35 positions in every second, is refused now. 4,775 rules, 649 of them with BYSETPOS, gave the times of python-dateutil 2.9. Only the rules of a time zone, and positions of BYSETPOS that add no time to a period, take more steps, and the documents say so. The reviewer wrote the last correction of the code (commit e5e862c29: no list of times is built before its steps are paid, and BYSETPOS builds only the times that its positions name); the coordinator, another agent, read it line by line before it went in, and two cases of `WalkerTest::aWalkSpendsExactlyItsSteps`, which pin the steps of BYSETPOS, fail without it. Compared token by token, the code of six classes has changed since 2.1.1 (`ContentLine`, `LineReader`, `ZoneReader`, `DirectDays`, `Plan` and `Walker`), and no other code under src/. |
| G4: the declared levels have evidence | Accepted | An earlier reviewer checked the five rows of the ASVS 5.0 map in SECURITY.md against the code. This review read the rows that changed since then and found the nine test classes that the map names. The level 2 row on availability (V15.2.2) rests on the corrections that G3 names, and tests pin what a rule and a time zone cost. No message has changed: 5,164 refused streams end with the same text as in 2.1.1. The 35 conformance tests, which check the sources against the rules of the Specification, and the 181 tests of the fail-closed group pass on this commit. |

The decision covers the commits after that revision as well: they add 6 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review used no real exports beyond the four fixtures and files built from them, and no other calendar program. It did not repeat the complete test suite, coverage, static analysis or mutation testing. The limits count bytes, components and steps, not memory or seconds: within the defaults one stream can need several hundred megabytes and one call can run for about half a minute, so the README gives values for files of strangers. An event without end on a time zone that only a file defines can be an hour off ten years after a write and a read, and the writer keeps one definition for each TZID; a public issue keeps these points.
