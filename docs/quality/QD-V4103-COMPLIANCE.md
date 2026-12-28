# QD-V4103-COMPLIANCE: kariricode/rate-limiter

**Status: INCOMPLETE — not admitted.** Maintenance candidate for 4.x.
The package retains its historical Specification 4.8.1, ARFA 1.3 level 1
and ASVS 5.0 level 2 declarations; Specification 4.10.3 is the normative
review reference. No new release, expanded assurance or application-level
ASVS conformance is claimed.

## Exact hosted predecessor evidence

PR #14 predecessor `1fc2e034fb52be0907601a8a7a02d4ac18d34f4f`,
[CI run 52038266984](https://github.com/KaririCode-PHP/rate-limiter/actions/runs/52038266984),
4/4 successful jobs with admitted DevKit 1.14.0. This supersedes the older
local-service-pending description, not the need to revalidate its successor.

| Control | Observed on predecessor |
|---|---|
| Full suites, PHP 8.4 / Redis 5.0 (minimum) and 7.4; PHP 8.5 lowest dependency versions / Redis 7.4 | 282 tests / 74,635 assertions in each lane, no skips, PASS |
| Style, PHPStan max, Psalm 1, complexity | PASS, 114 methods, zero exemptions |
| Algorithmic scan | 33 files, zero findings |
| Mutation | 585 generated, 532 direct kills, 53 escapes, no errors/timeouts; MSI/covered MSI 90.94%, mutation coverage 100% |
| Fail-closed suite | 34 tests / 8,479 assertions, PASS |
| Documentation | 1 executable passed, 5 illustrative not run |
| Specification | 7 passed, 1 warning comparing historical 4.8.1 declaration to DevKit's embedded 4.10.1 |
| Dependency audits (both locks), dependency review, secret scan/self-test, SBOM | PASS; 117 components, 227 edges, zero unresolved requirements |

The previously approved controlled main-only recalibration and same-path A/B
runs are in PR #14. The committed PHP 8.4.28 instruction references are
rate-limiter-attempt: 37,496,519 OPcache / 31,806,860 JIT; middleware:
57,922,259 OPcache / 46,382,686 JIT. No workload, reference or tolerance
is changed by this documentation increment. No new benchmark is claimed.

## Release disposition

The latest stable 4.2.1 tag precedes main's #13 change to the development-only
HTTP implementation. PR #14 preserves production behaviour and runtime
constraints while adopting the new engineering toolchain. The next compatible
maintenance release is a patch candidate after actual admission; no new major
version is assumed. `kariricode/http` remains a development dependency.

## Documentation successor — local controls

All 33 public `@api` types retain the C2–C5 labels and now have fenced
examples. Of those, 32 are executable without a specialized deployment;
the RedisStore example requires ext-redis and a disposable service and is
explicitly illustrative. The README has complete local, adaptive-policy and
PSR-15 examples. DevKit 1.14.2 (admitted, PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`), PHP
8.4.29: 35 examples passed, five illustrative not run, zero failures. The
previous evidence recorded one executable example. PHP token comparison
(excluding comments, docblocks and whitespace) confirms that all 33 changed
source files have identical executable tokens. Tests, locks, CI workflows,
configurations and instruction references are unchanged.

| Local control | Observation |
|---|---|
| Unit | 206 tests / 63,050 assertions, zero skips |
| Conformance | 32 tests / 10,660 assertions, zero skips |
| Code style, PHPStan max, complexity, perf:audit | PASS, 114 methods, zero breaches; 33 files, zero findings |
| Docs lint/verify/references, examples, spec check, secret scan/self-test | PASS, historical 4.8.1 warning only |
| Both locked dependency audits and SBOM | PASS; 117 components, 227 edges, zero unresolved requirements |
| Two unchanged workload totals | PASS, not an absolute instruction measurement |
| Psalm level 1 | BLOCKED locally: ext-redis not installed, Redis and RedisException unresolved; no suppression or baseline introduced |
| Fail-closed | 34 cases, 8,460 assertions, 7 service-dependent skips; incomplete as a full local control |
| Full integration and mutation | NOT_RUN locally; the hosted lane must execute without skips |
| Absolute instruction benchmark | NOT_RUN locally; Valgrind and recorded PHP 8.4.28 environment unavailable |

## Outstanding controls

Current exact-revision hosted and local checks, measured coverage, G2
content review, G3 independent no-P0 review, and G5 complete disposition
remain required. The existing ASVS declaration is not an independently
verified G6 receipt. V15.1.1 risk-based dependency remediation targets
remain pending explicit owner approval for this package. Do not publish
until every applicable control has passed against the intended revision.
