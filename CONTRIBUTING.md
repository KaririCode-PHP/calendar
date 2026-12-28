# Contributing

## Gates

```bash
composer install     # from composer.lock: kariricode/exception, kariricode/contract, psr/clock
kcode init           # install the toolchain pinned in devkit.php into .kcode/
composer check       # cs-check, phpstan (max), psalm (1), complexity, perf-audit, the suites, mutation
composer security    # audit of the runtime and the toolchain, secret scan, the fail-closed tests
composer sbom        # CycloneDX 1.5 SBOM
kcode assure --profile=fast   # while working: style, analysis, complexity, loop audit
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs. Install the release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, on PHP 8.4. Mutation testing needs pcov or Xdebug. `kcode assure --plan` prints the controls `devkit.php` selects for `kcode assure`.

The tests that check a refusal carry the group `fail-closed`: `kcode test --group=fail-closed`. The suites need no service. `tests/Fixture/Ics` holds exports in the shape Google Calendar, Outlook and Apple Calendar write them; `tests/Fixture/Dateutil` holds 320 rules with the times python-dateutil gives, and `generate.py` beside it regenerates them (python-dateutil 2.9).

## Code rules (KaririCode Specification 4.11.0)

- **Files.** `declare(strict_types=1)`, one type per file, PSR-4, PER Coding Style.
- **Type docblocks.** Each states the domain role, its preconditions, thread-safety and side effects, a usage example and references (§17), and one tier of §32.3. The conformance suite checks the markers.
- **Prohibited.** Zero-argument getters, setters, `toArray()`/`fromArray()`, magic methods, static state, inheritance other than an exception's family base, error suppression with `@`, patterns anchored with `$`, positional arguments in a call of three or more.
- **Immutability.** Every class is final and readonly, but the exceptions, the budget of an expansion and the zone cache of a stream (ADR-002, ADR-005).
- **The RFC.** A rule of SPEC-001 cites the section of RFC 5545 it follows, and a test checks it. A recurrence behaviour that differs from python-dateutil says why in ADR-002.
- **Strictness.** What the package does not implement is refused, never ignored: EXRULE, RANGE, RDATE of type PERIOD, an unknown zone. A change that relaxes a check needs an ADR and a test that shows what it still refuses.
- **Bounded work.** Every loop over input either runs over data already bounded by `CalendarLimits` or charges the budget of the expansion.
- **Exceptions.** One final class per code of `CalendarCode`, whose private constructor fixes it; one named constructor per rule, in a fixed text that never repeats a value the stream or the caller gave; what varies is typed data. A new code takes the next free number of its range (ADR-006, ADR-007; `ExceptionShapeTest`, `NamedConstructorsTest`).
- **Complexity.** Cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 (§13). `tools/complexity-baseline.json` lists accepted breaches with their reasons; it may only shrink.
- **Tests.** Every bug fix ships with a test that fails without it.

## Decisions and releases

- **ADRs** go in `docs/adr/` with Status, Date, and the sections Context, Decision, Consequences, Alternatives Considered and References, in that order.
- **Commits** follow Conventional Commits.
- **Releases** follow Semantic Versioning. Tags should be signed (`git tag -s`).
