# QD-V4110-COMPLIANCE: kariricode/rate-limiter

Quality record of version 4.3.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`f998b9abc`](https://github.com/KaririCode-PHP/rate-limiter/commit/f998b9abc68d2b0703e2e9a0f89d33bcfb29d6db),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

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
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | rate-limiter-attempt: 36,683,512 opcache (-2.17%), 31,377,853 jit (-1.35%); rate-limiter-middleware: 56,433,252 opcache (-2.57%), 45,637,664 jit (-1.61%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 283 tests, 74,658 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (396 of 396), domain 100.00% (306 of 306); branches: 91.58% (337 of 368), domain 90.42% (283 of 313) (a lower bound: 2 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 91%, 585 mutants, 51 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 32 tests, 10,677 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 34 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 35 run, 5 illustrative | pass |

## Reproduction

[CI run 52406386833](https://github.com/KaririCode-PHP/rate-limiter/actions/runs/52406386833) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`695e7684ee36556314849af8b34726fb97fbcfea`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review accepted the documentation of 4.2.2. This review read every line that changed since then, compared the version and the required kariricode/exception ^3.0 in all documents, ran the documented examples (35 passed, 5 are marked illustrative), and added one sentence: the changelog now says what an application does that still needs 2.x. |
| G3: a manual review for P0 issues | Accepted, no P0 | An earlier manual review of 4.2.2 found no critical defect, and no file under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced, built the exceptions of all 15 named constructors of the package with kariricode/exception 2.2.2 and 3.0.1, and tried a failing store in both failure modes, the five algorithms and the HTTP middleware: the results are the same with both. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 are the same in composer.json, the README and SECURITY.md. An earlier review accepted the evidence for 4.2.2, and it has not changed since: the only change in the tests is a new one, for a cost above the limit of SlidingWindow, and it fails when that code is altered. |

The decision covers the commits after that revision as well: they add one correction of documents that the reviewer proposed and this record,
and change nothing else.

The review did not repeat the full test suite, the static analysis or the mutation testing; the gates of this record cover them. Its probes did not use a Redis server. The limits of 4.2.2 remain, and in each the limiter refuses instead of admitting: reset() can return normally when Redis rejects the delete command, AdaptiveQuota with a cost above 1 can raise an exception under load, and very large quota values fail with an unclear error. SPEC-001 does not define the waiting time that SlidingWindow gives for a cost above its limit; RateLimiter refuses such a cost first, with code 8301, so only a direct call of the algorithm or of a store sees it.
