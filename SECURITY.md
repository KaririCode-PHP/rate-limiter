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

Report vulnerabilities privately, through GitHub's [security advisories](https://github.com/KaririCode-PHP/rate-limiter/security/advisories/new) or to [security@kariricode.org](mailto:security@kariricode.org), not in a public issue. Include the affected version, a description and, if possible, a reproduction.

Supported version: the latest 4.x release. A draft candidate is not a
new supported release until the mandatory controls are independently verified.

Security-relevant behaviour of this package:

- fail closed by default: while the store is down, a limiter denies and dispatches `RateLimitStoreFailed` (ADR-003);
- caller keys never reach Redis or events in clear: they are digested with HMAC-SHA-256 under the application's `KeySecret` (ADR-005);
- the secret never appears in dumps, logs, traces or serialized output;
- exception messages state the broken rule and never repeat the rejected input (Specification E-047);
- denials are values, not exceptions; every `catch` in `src/` rethrows or defers to `FailureMode` (conformance suite).

Threat model: [docs/security/THREAT-MODEL.md](docs/security/THREAT-MODEL.md). Quality and supply-chain status: [current candidate record](docs/quality/QD-V4103-COMPLIANCE.md).

## ASVS 5.0 requirement map

The target is level 2. ASVS verifies applications, so each row names what
the package does and what stays with the application; the threat model
gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V11.4.1 approved hashes | 1 | caller keys are digested with HMAC-SHA-256 under the `KeySecret` before they reach Redis or an event (ADR-005); a short secret is refused without being echoed | — | `digestIsHmacSha256UnderTheSecret`, `differentSecretsGiveUnrelatedDigests`, `shortSecretsAreRejectedWithoutEchoingThem` |
| V2.3.4 concurrent updates | 2 | each decision is one Lua script that reads Redis time and touches one key, so concurrent requests cannot spend the same quota twice; the in-memory store gives the same decisions | — | `luaScriptAgreesWithThePhpReference`, `scriptReadsRedisTimeTouchesOnlyKeys1AndUsesEveryArgument`, `eachDecisionTouchesOneKeyThatExpires`, `redisStoreAndInMemoryStoreGiveTheSameDecisions` |
| V2.4.1 anti-automation | 2 | token bucket, GCRA, fixed and sliding windows and a sliding log bound how often a key may act; `RateLimitMiddleware` answers a denial with 429, `Retry-After` and a problem body; a cost that can never be admitted is refused without touching the store | choose the limit and the key of each route; take client addresses from REMOTE_ADDR or a trusted-proxy resolver, never from a raw `X-Forwarded-For` | `denialIs429WithRetryAfterAndAProblemBody`, `freshKeyAdmitsExactlyItsCapacityAtOneInstant`, `gcraAdmitsTheBurstBackToBackThenOnePerInterval`, `slidingLogCountsExactlyOverTheTrailingPeriod`, `rejectsCostsThatCanNeverBeAdmittedWithoutTouchingTheStore` |
| V13.3.1 secrets management | 2 | `KeySecret` holds the value in a `SensitiveParameterValue`: it cannot be serialized and stays out of dumps, JSON and stack traces | read the secret from the environment or a secret store | `theSecretCannotBeSerialized`, `theSecretNeverAppearsInDebugOutputOrJson`, `theSecretStaysOutOfStackTraces` |
| V14.2.2 sensitive data in server-side caches | 2 | the storage key holds the HMAC of the caller key (an address, a user id), never the key itself, and separates algorithms; a key expires once its quota is back | secure the server, backups and deployment data-retention policy | `storageKeyHashesTheCallerKeyAndSeparatesAlgorithms`, `keyExpiresOneSecondAfterItsQuotaIsBack` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; the locks are audited | keep the application's own inventory | `composer security`, `composer sbom` |
| V16.2.5 sensitive data in logs | 2 | every attempt dispatches one event, carrying the digest, never the raw key | — | `everyAttemptDispatchesOneEvaluatedEventWithoutTheRawKey`, `p5EveryAttemptIsObservableWithoutTheRawKey` |
| V16.4.1 log injection | 2 | exception messages state the broken rule and never repeat the rejected value (E-047) | — | `messagesNeverRepeatTheRejectedValue` |
| V16.5.2 external resource failures | 2 | a store failure is typed, keeps its cause and dispatches `RateLimitStoreFailed`; a command Redis rejected keeps only its error class | — | `anUnreachableStoreKeepsTheCauseAndARejectedCommandOnlyItsErrorClass`, `storeFailuresAreTypedWithoutLeakingIntoTheDomain` |
| V16.5.3 fail securely | 2 | while the store is down a limiter denies with a retry hint (fail closed, ADR-003); failing open takes an explicit `FailureMode`; every `catch` in `src/` rethrows or defers to it | choose FailClosed for every security-sensitive limit; FailOpen is only non-security traffic shaping and does not satisfy the protective control | `storeFailureFailsClosedByDefault`, `storeOutageFailsClosedAt429`, `failOpenAdmitsOnlyWhenChosenExplicitly`, `catchBlocksNeverFailOpenSilently` |

Shared state across requests on persistent runtimes: the package has no
property hooks and no mutable static state
(`noPropertyHooksAndNoMutableStaticState`).


## Supply chain and remediation

The runtime uses the governed Contract and Exception packages and the
PSR interface packages. `kariricode/http` is a development-only PSR-7/PSR-17
implementation. Runtime and toolchain locks are committed and audited;
`composer sbom` generates CycloneDX from those locks. The CI-pinned
DevKit release and artifact provenance are verified. A signed tag and
independently verified exact-revision G6 receipt are shipment requirements.

Private reporting follows Specification §24.6. The risk-based dependency
remediation targets required by ASVS V15.1.1 remain pending the maintainer's
approval for this package; this document does not invent or claim an
approved remediation policy. The current candidate is not admitted.
