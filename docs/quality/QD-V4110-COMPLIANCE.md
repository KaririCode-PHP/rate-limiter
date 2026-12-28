# QD-V4110-COMPLIANCE: kariricode/rate-limiter

Quality record of version 4.2.2 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`89616fbe7`](https://github.com/KaririCode-PHP/rate-limiter/commit/89616fbe7edeac61ef127c2f59023c2b33e2aab2),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 58 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 114 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 33 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | rate-limiter-attempt: 36,683,512 opcache (-2.17%), 31,377,853 jit (-1.35%); rate-limiter-middleware: 56,423,252 opcache (-2.59%), 45,637,664 jit (-1.61%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 282 tests, 74,656 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.75% (395 of 396), domain 99.67% (305 of 306); branches: 91.85% (338 of 368), domain 90.73% (284 of 313) (a lower bound: 1 property test with thousands of iterations left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 90%, 585 mutants, 53 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 32 tests, 10,677 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 34 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 35 run, 5 illustrative | pass |

## Reproduction

[CI run 52353778846](https://github.com/KaririCode-PHP/rate-limiter/actions/runs/52353778846) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`89616fbe7edeac61ef127c2f59023c2b33e2aab2`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review compared the README, SECURITY.md, the threat model and the documentation index with the code. This review read every later change, the 4.2.2 changelog section and the README sections on purpose, quotas, limits and conformance, and confirmed by a run with all five algorithms that AdaptiveQuota lowers the largest cost as the new limit describes; stale version labels and file counts were listed for correction. |
| G3: a manual review for P0 issues | Accepted, no P0 | The earlier manual review found no critical defect in the algorithms, the handling of malformed store replies, the protection of the key secret or the numeric limits. With comments removed, src/ is identical to 4.2.1; the fail-closed group passes, with its 7 Redis tests skipped in this review because no server was available. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README, specification and SECURITY.md. The earlier review confirmed the ASVS rows against code and tests; the missing level 1 requirement, V15.1.1, is now met by the published remediation deadlines. |

The decision covers the commits after that revision as well: they add 5 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The reviewer did not run the Redis scripts against a server; the integration suite in CI does. Three limits remain, and in each the limiter refuses instead of admitting: reset() can return normally when Redis rejects the delete command, AdaptiveQuota with a cost above 1 can raise an exception under load, and very large quota values fail with an unclear error. The full test suites and the static analysis were not repeated by the reviewer.
