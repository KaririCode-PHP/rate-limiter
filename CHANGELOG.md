# Changelog

## [Unreleased]

### Added

- `Quota::$nominal`, the quota that `scaled()` started from, and
  `Quota::LARGEST_PRODUCT`.

### Changed

- A cost that only the whole quota admits is refused while `AdaptiveQuota` reduces it,
  with a decision and a `Retry-After`. Before, `attempt()` and the middleware threw
  RL-8301 under load
  ([ADR-011](docs/adr/ADR-011-a-reduced-quota-refuses.md)).

### Fixed

- `reset()` throws RL-8311 when Redis answers the delete with an error, for example
  because its configuration renamed `DEL`. Before, it returned as if the key were free.
- A quota whose limit or burst times its period in milliseconds is above 10^18 is
  refused with RL-8330 and the largest value. Before, values near the largest integer
  ended in a `TypeError` or in a wrong wait.
- `SlidingWindowLog` answers a direct call with a cost above the limit with the whole
  period. Before, PHP warned about an undefined array key, and the script failed in
  Redis.

### Tests

- The development requirement on `kariricode/http` accepts 7.0 beside 6.x. The middleware uses
  only PSR-7, PSR-15 and PSR-17, so nothing that 7.0 changes reaches it.

## [4.3.0] — 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that still needs 2.x stays on 4.2.2, the last release that accepts it; with a range such as
  `^4.0`, Composer chooses that release.

## [4.2.2] — 2026-12-28

### Changed

- No runtime change: `src/` differs from 4.2.1 only in docblocks, so there is
  nothing to do when you upgrade.
- Development only: CI runs KaririCode Devkit 1.15.0, and the tests build PSR-7
  messages with `kariricode/http` instead of `nyholm/psr7`.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The docblock examples and the README quickstarts, for quotas and for the
  PSR-15 middleware, are complete programs. Only the `RedisStore` examples need
  a Redis server.
- Correct the security control references, the supported version and the
  supply-chain section of `SECURITY.md`, and the layout in `docs/README.md`.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).

## [4.2.1] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [4.2.0] — 2026-12-18

### Changed

- `RateLimit` follows draft-ietf-httpapi-ratelimit-headers-12, which
  renamed the parameters of draft 11: `"{policy}";a={available};w={window}`
  instead of `r` and `t`, with the same values (`w` is the time to a full
  quota while allowed and the Retry-After delay on a denial).
  `RateLimit-Policy` keeps `q` and `w`. A client that parsed `r` and `t`
  reads `a` and `w`.

### Fixed

- A limiter name or a header policy name with a trailing newline was
  accepted: the patterns ended with `$`, which also matches before a final
  newline. They end with `\z`.

## [4.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-010). Nothing a 4.0
caller uses is removed.

### Added

- Typed failure data: `ConfigurationException::$setting` and `$minimum`,
  `StoreUnavailableException::$errorClass`, `ValidationException::$cost` and
  `$capacity` (set by `costAboveCapacity()`, which takes them as optional
  arguments), `UnknownLimiterException::$name` (set by `notRegistered()`,
  which takes it as an optional argument).
- Instruction lanes `rate-limiter-attempt` and `rate-limiter-middleware`,
  with their baseline in `tools/quality/devkit-instructions.json` and
  `composer perf-cachegrind` (§13.4). 4.1.0 counts the same instructions as
  4.0.1 in the lanes, within 0.015%.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite.

### Changed

- `UnknownLimiterException` (RL-8320) also implements `Configuration`, which
  an edge reads first: asking a registry for a limiter it never registered
  is a fault of the server, not 404. `NotFound` stays until 5.0.0.
- The message of RL-8311 is the fixed text "Rate-limit store rejected the
  command."; the Redis error class it carried is `$errorClass`. Messages are
  not part of the compatibility promise (§32.3).
- The inline `@var` of `KeySecret::digest()` names the tool limitation it
  works around (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by SHA-256;
  `composer.json` declares Specification 4.8.1.

## [4.0.1] — 2026-12-17

Tests only; the code is the same as in 4.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of `src/`
  and `tests/` to the project structure of the KaririCode Specification
  (§31); the §30 rule moves out of `SourceConformanceTest` into
  `NamedArgumentsTest.php`, where every package keeps it.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.11.

## [4.0.0] — 2026-12-16

First release on Packagist. The entry was drafted on 2026-11-27 and revised
before release for KaririCode Specification 4.6.0 and KaririCode Devkit 1.8.0:
a stability tier on every public type, README examples that CI runs, the
README's Compatibility and Limits sections, and the quality record
docs/quality/QD-V460-COMPLIANCE.md. The repository is
KaririCode-PHP/rate-limiter.

Rewrite of 3.1 against Spec V4.3.3 / ARFA 1.3, implementing `KaririCode\Contract\Resilience\RateLimiter` from `kariricode/contract` 2.11. 3.1 could not run (see Fixed); this list is the upgrade guide.

### Breaking
- Implements the contract's `RateLimiter`; results expose `allowed`, `limit`, `remaining`, `retryAfter`, `resetAfter` as properties.
- Requires `kariricode/contract` ^2.11 and `kariricode/exception` ^2.0.2.
- `RateLimiter(name, algorithm, quotas, store, secret, onStoreFailure, events)`; the `namespace` parameter is gone. `secret` is a required `KeySecret` (≥ 32 bytes) that keys every key digest.
- `check()` → `peek()`. `attemptBulk()` removed: it consumed partially when a later key was denied.
- Denials never throw: `throwOnExceeded` and `RateLimitExceededException` removed.
- `LeakyBucketAlgorithm` → `Gcra`; algorithm classes drop the `Algorithm` suffix.
- Storage key `rl:{name}:{algorithm}:{HMAC-SHA-256}`: 3.1 counters are ignored.
- Exceptions: four final classes on the `kariricode/exception` 2.0 family bases, one contract family each — `ValidationException` (Validation, `\DomainException`), `ConfigurationException` (Configuration, `\InvalidArgumentException`), `StoreUnavailableException` (Runtime), `UnknownLimiterException` (NotFound, `\OutOfBoundsException`). Codes are `RlCode` cases in block 8300–8399 (prefix RL), as CODE-BLOCKS.md of `kariricode/exception` registers it; `$e->errorCode` is the case and `getCode()` its integer. Messages start with `[RL_83xx]` and never repeat the rejected value (ADR-007, ADR-009).
- `RateLimiterServiceProvider` implements `KaririCode\Contract\DI\ServiceProvider`.
- Array configuration and `RateLimiterConfigValidator` removed; quotas are `Quota` objects.

### Fixed
- Compile error: property hooks on the readonly `RateLimitResult` (now Spec erratum E-040).
- `RedisRateLimitStorage` wrote to a readonly property on every call.
- phpredis `eval`/`evalSha` called with a wrong signature; the NOSCRIPT fallback could never run.
- Default namespace built from dotted limiter names was rejected by the validator (boot failure).
- `check()` read the wrong Redis type for fixed window, sliding window and sliding log.
- Negative `remaining` from the sliding window broke every denial above the limit.
- `CacheRateLimitStorage` could never be constructed.
- Application clock inside scripts; fixed 3600 s token-bucket TTL; keys derived inside Lua (Cluster); sliding-log member collisions; implicitly nullable parameters (deprecated in PHP 8.4).

### Removed (and where it lives now)
- Metrics collector, Prometheus export, event subscriber → Observability consumes `RateLimitEvaluated`.
- `RateLimitResultSerializer`, `toJson()` → `Integration\Http\RateLimitHeaders`; other formats belong to consumers.
- `RateLimitFlowStep`, `AsyncRateLimiter` → ProcessorPipeline decorator typed against the contract.
- `CacheRateLimitStorage`, `PipelineCapable`, `LuaScriptCapable`, `RedisPipeline` → `RateLimitStore` port.
- `#[RateLimit]`, `#[RateLimitBy]` (no reader existed), `AlgorithmType` (unmeasured figures), `AdaptiveStrategy` (unused).

### Added
- `Gcra`; stateless `AdaptiveQuota` with the `LoadSignal` port; `FailureMode`; PSR-14 events; IETF `RateLimit`/`RateLimit-Policy` fields; `RateLimiterRegistry`; `RateLimiter::capacityFor()`; Lua↔PHP equivalence suite; conformance suite.
- `KeySecret`: keyed digests (HMAC-SHA-256) for storage keys and events; the secret stays out of debug output, traces and serialization.
- `InMemoryStore` evicts expired keys and implements `Countable`.
- `RlCode`, the code table, checked against the registry by `CodeBlockRegistryTest`.
- Quality gates through KaririCode Devkit with the committed configs (ADR-008): `composer complexity` (the ecosystem checker), the named-argument rule in the conformance suite, `composer mutation` (one thread), `composer security` (validate, audit of the runtime and toolchain locks, secret scan with self-test, fail-closed group), `composer sbom`; `composer.lock` committed. GitHub Actions run the gates against Redis 7.4 and the suites against Redis 5.0 and on PHP 8.5 with the lowest dependencies.
