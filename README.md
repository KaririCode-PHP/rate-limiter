# KaririCode Rate Limiter

[![CI](https://github.com/KaririCode-PHP/rate-limiter/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/rate-limiter/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Atomic, distributed rate limiting: token bucket, GCRA, fixed and sliding windows and a sliding log, run in Redis.

Each decision is one Redis script over one key, timed by the Redis clock; the same rules run in PHP for tests and single-process workers. Implements the ecosystem port `KaririCode\Contract\Resilience\RateLimiter`.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Algorithms](#algorithms)
- [Stores](#stores)
- [Quota policies](#quota-policies)
- [HTTP integration](#http-integration)
- [Observability](#observability)
- [Configuration](#configuration)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Version 3.1 could not run (compile error in `RateLimitResult`, wrong phpredis calls, provider failing at boot — see CHANGELOG), and every consumer in the ecosystem reached it through duck typing. 4.0.0 implements the typed port from `kariricode/contract`, keeps all state in Redis so decisions hold under PHP-FPM, returns denials as values and fails closed by default.

## Requirements

PHP ^8.4, `kariricode/contract` ^2.11 (the `Resilience` ports, the exception families and the DI interfaces) and `kariricode/exception` ^2.0.2 (the family bases and the code table). `RedisStore` needs ext-redis ≥ 6.0 and Redis ≥ 5.0 (scripts read `TIME`, which needs effects replication; CI runs the Redis suite on 5.0.14 and 7.4).

## Installation

```bash
composer require kariricode/rate-limiter
```

Every limiter needs a `KeySecret`: at least 32 bytes, the same in every process that shares the store, kept outside the code (e.g. `bin2hex(random_bytes(32))` in the environment). It keys the digests that replace raw keys in Redis and in events.

## Usage

```php
// illustrative — needs a Redis server and ext-redis
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\RedisStore;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;

$redis = new \Redis();
$redis->connect('127.0.0.1', 6379);

$limiter = new RateLimiter(
    name: 'api',
    algorithm: new TokenBucket(),
    quotas: new FixedQuota(Quota::perMinute(600, burst: 60)),
    store: new RedisStore($redis),
    secret: new KeySecret((string) getenv('RATE_LIMIT_SECRET')),
);

$decision = $limiter->attempt($accountId);

if (!$decision->allowed) {
    // Retry in $decision->retryAfter seconds; nothing was consumed.
}
```

`peek()` answers the same question without consuming; `reset()` restores the quota; `capacityFor($key)` is the largest cost `attempt()` can ever admit for that key.

## Algorithms

| Class | Capacity | State per key | Use when | Watch out |
|---|---|---|---|---|
| `TokenBucket` | burst | hash | APIs that tolerate short bursts | — |
| `Gcra` | burst | one number | smooth traffic; `burst: 1` spaces requests evenly | — |
| `FixedWindow` | limit | hash | cheap internal limits | up to 2× limit across a window boundary |
| `SlidingWindow` | limit | hash | strict public APIs | estimate assumes the previous window was evenly spread |
| `SlidingWindowLog` | limit | sorted set | exact counting (audit, MFA) | memory grows with the limit |

No throughput figures are published: none has been measured yet (SPEC-001 G-08).

## Stores

- `RedisStore(\Redis)` — atomic across processes and servers; EVALSHA with EVAL fallback; Redis Cluster safe (one key per script). Use a connection without `OPT_SERIALIZER`, and one connection per coroutine on persistent runtimes.
- `InMemoryStore(ClockInterface)` — exact PHP reference for tests, CLI and single-process workers. Not shared: under PHP-FPM every request would start with a full quota. Expired keys are evicted as the map grows, so memory stays within about twice the keys written during one TTL.

## Quota policies

```php
// illustrative — $accounts and $loadSignal are your application's
use KaririCode\RateLimiter\Core\Policy\AdaptiveQuota;
use KaririCode\RateLimiter\Core\Policy\TieredQuota;
use KaririCode\RateLimiter\ValueObject\Quota;

$plans = new TieredQuota(
    tiers: ['free' => Quota::perHour(100), 'pro' => Quota::perHour(10_000)],
    tierOf: fn(string $accountId): string => $accounts->planOf($accountId),
    fallback: 'free',
);

$adaptive = new AdaptiveQuota(base: $plans, signal: $loadSignal, floor: 0.25);
```

Unknown tiers fall back to the most restrictive tier. `AdaptiveQuota` is stateless and reads a `LoadSignal` on every call — ARFA P3, meaningful on level-2 runtimes (Swoole, RoadRunner, FrankenPHP workers).

## HTTP integration

```php
// illustrative — $limiter is the limiter of the first example
use KaririCode\RateLimiter\Integration\Http\RateLimitHeaders;
use KaririCode\RateLimiter\Integration\Http\RateLimitMiddleware;

$middleware = new RateLimitMiddleware(
    limiter: $limiter,
    keyOf: static function (ServerRequestInterface $request): string {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($address) ? $address : 'unknown';
    },
    headers: new RateLimitHeaders(policy: 'api', windowSeconds: 60),
    responses: $psr17Factory,
    streams: $psr17Factory,
);
```

Responses carry `RateLimit-Policy` (`q` the limit, `w` the window) and `RateLimit` (`a` the available quota, `w` the effective window), from draft-ietf-httpapi-ratelimit-headers-12, not yet an RFC. Denials are `429` with `Retry-After` and an RFC 9457 problem body, and their effective window `w` ends with `Retry-After` (draft §5); `legacy: true` adds `X-RateLimit-Limit`/`X-RateLimit-Remaining`. Never key on raw `X-Forwarded-For`: clients forge it to get a fresh quota per request.

## Observability

Every `attempt()` dispatches `RateLimitEvaluated` (limiter, algorithm, the first 16 hex digits of the keyed digest, cost, result, duration in ns); store failures dispatch `RateLimitStoreFailed`. Raw keys never leave the limiter. With KaririCode\Observability:

```php
// illustrative — $dispatcher and $registry are your application's
use KaririCode\RateLimiter\Event\RateLimitEvaluated;

$dispatcher->addListener(RateLimitEvaluated::class, function (RateLimitEvaluated $event) use ($registry): void {
    $registry->increment('rate_limit.decisions', 1.0, [
        'limiter' => $event->limiter,
        'outcome' => $event->result->allowed ? 'allowed' : 'denied',
    ]);
});
```

## Configuration

```php
use KaririCode\RateLimiter\Core\Algorithm\SlidingWindowLog;
use KaririCode\RateLimiter\Core\RateLimiterRegistry;
use KaririCode\RateLimiter\Enum\FailureMode;
use KaririCode\RateLimiter\Provider\RateLimiterServiceProvider;

$provider = new RateLimiterServiceProvider(static function (): RateLimiterRegistry {
    $redis = new \Redis();
    $redis->connect('127.0.0.1', 6379);
    $store = new RedisStore($redis);
    $secret = new KeySecret((string) getenv('RATE_LIMIT_SECRET'));

    return new RateLimiterRegistry(
        api: new RateLimiter(
            name: 'api',
            algorithm: new TokenBucket(),
            quotas: new FixedQuota(Quota::perMinute(600, burst: 60)),
            store: $store,
            secret: $secret,
            onStoreFailure: FailureMode::FailOpen,
        ),
        login: new RateLimiter(
            name: 'login',
            algorithm: new SlidingWindowLog(),
            quotas: new FixedQuota(Quota::of(5, 900)),
            store: $store,
            secret: $secret,
        ),
    );
});
```

The provider implements `KaririCode\Contract\DI\ServiceProvider`. `FailureMode::FailClosed` (default) denies while the store is down; choose `FailOpen` only for limiters that do not protect a security path.

## Limits

- Fail-closed by default: while the store is down, limiters answer 429 for everyone, with `Retry-After: 1` ([ADR-003](docs/adr/ADR-003-fail-closed-by-default.md)).
- The Redis connection must not use `OPT_SERIALIZER`: arguments are sent raw ([ADR-002](docs/adr/ADR-002-redis-clock-single-key-noscript.md)).
- `InMemoryStore` is exact but per process: it is for tests, CLI tools and single-process workers, not for several workers ([ADR-001](docs/adr/ADR-001-one-rule-two-executors.md)).

## Architecture

| Path | Files | Role |
|---|---|---|
| `src/Contract` | 4 | ports: Algorithm, RateLimitStore, QuotaPolicy, LoadSignal |
| `src/ValueObject` | 5 | Quota, RateLimitResult, Evaluation, AlgorithmState, KeySecret |
| `src/Core` | 3 | RateLimiter, RateLimiterRegistry, SystemClock |
| `src/Core/Algorithm` | 5 | TokenBucket, Gcra, FixedWindow, SlidingWindow, SlidingWindowLog |
| `src/Core/Store` | 2 | RedisStore, InMemoryStore |
| `src/Core/Policy` | 3 | FixedQuota, TieredQuota, AdaptiveQuota |
| `src/Enum` | 1 | FailureMode |
| `src/Event` | 2 | RateLimitEvaluated, RateLimitStoreFailed |
| `src/Exception` | 5 | RlCode + 4 exceptions on the kariricode/exception bases |
| `src/Integration/Http` | 2 | RateLimitMiddleware, RateLimitHeaders |
| `src/Provider` | 1 | RateLimiterServiceProvider |
| `tests` | 19 | Unit, Integration (Redis), Conformance |
| `tools` | 4 | the ecosystem complexity checker and its baseline, secret scan, SBOM |

Details: [docs/README.md](docs/README.md). Quality gates and measured results: [QD-V480](docs/quality/QD-V480-COMPLIANCE.md). Working on the package: [CONTRIBUTING.md](CONTRIBUTING.md). Security policy: [SECURITY.md](SECURITY.md).

## Ecosystem

```
      kariricode/contract ^2.11  Resilience\RateLimiter · RateLimitDecision · Exception\* · DI\*
          ▲ implements                    ▲ typed against
  kariricode/rate-limiter        Authenticator · DataFlow · Observability · ProcessorPipeline
    │ PSR-14 events ───────────▶ Observability (metrics · logs · traces)
    │ PSR-15 middleware ───────▶ HTTP pipelines
    └ \Redis (phpredis) ───────▶ Redis >= 5.0
```

Consumers that only receive the port (DataFlow, ProcessorPipeline, Observability's `RateLimitedLogger`) need nothing from this package. Applications that build limiters pass a `KeySecret` (see [Installation](#installation)); one limiter per policy, e.g. the Authenticator's IP and principal limiters built with `Quota::of(20, 900)` and `SlidingWindowLog`.

## Errors

Codes come from block 8300–8399, which CODE-BLOCKS.md of `kariricode/exception` registers for the RateLimiter under the prefix RL. `$e->errorCode` is the `RlCode` case and `getCode()` its integer; messages start with `[RL_83xx]` and never repeat the rejected value (E-047); the data a handler needs is typed: `$setting` and `$minimum` of a configuration failure, `$cost` and `$capacity` of RL-8301, `$errorClass` of RL-8311, `$name` of RL-8320. Each exception extends the `kariricode/exception` base of one family of `kariricode/contract` 2.11 (ADR-009); RL-8320 is also `Configuration`, which an edge reads first, and three classes carry several codes until 5.0.0 ([ADR-010](docs/adr/ADR-010-specification-4-8-1.md)).

| Code | `RlCode` case | Exception (family) | Factory | Meaning |
|---|---|---|---|---|
| RL-8300 | `InvalidCost` | `ValidationException` (Validation) | `invalidCost` | `attempt()` with a cost below 1 |
| RL-8301 | `CostAboveCapacity` | `ValidationException` (Validation) | `costAboveCapacity` | the cost can never be admitted; check `capacityFor()` first |
| RL-8302 | `InvalidDecision` | `ValidationException` (Validation) | `invalidDecision` | a `RateLimitResult` outside its invariants |
| RL-8310 | `StoreUnreachable` | `StoreUnavailableException` (Runtime) | `unreachable` | connection error or timeout |
| RL-8311 | `CommandRejected` | `StoreUnavailableException` (Runtime) | `commandRejected` | Redis error reply (only its class is kept, in `$errorClass`) |
| RL-8312 | `MalformedReply` | `StoreUnavailableException` (Runtime) | `malformedReply` | unexpected script reply |
| RL-8320 | `UnknownLimiter` | `UnknownLimiterException` (Configuration; NotFound until 5.0.0) | `notRegistered` | registry lookup of an unregistered name |
| RL-8330 | `InvalidQuota` | `ConfigurationException` (Configuration) | `invalidQuota` | quota limit, period or burst below 1 |
| RL-8331 | `InvalidScaleFactor` | `ConfigurationException` (Configuration) | `invalidScaleFactor` | `Quota::scaled()` factor not finite and above 0 |
| RL-8332 | `InvalidName` | `ConfigurationException` (Configuration) | `invalidName` | limiter or header policy name |
| RL-8333 | `InvalidTiers` | `ConfigurationException` (Configuration) | `invalidTiers` | the fallback tier is not defined |
| RL-8334 | `WeakSecret` | `ConfigurationException` (Configuration) | `weakSecret` | `KeySecret` shorter than 32 bytes |
| RL-8335 | `InvalidFloor` | `ConfigurationException` (Configuration) | `invalidFloor` | `AdaptiveQuota` floor outside (0, 1] |
| RL-8336 | `InvalidWindow` | `ConfigurationException` (Configuration) | `invalidWindow` | `RateLimitHeaders` window below 1 second |
| RL-8337 | `InvalidCostSetting` | `ConfigurationException` (Configuration) | `invalidCostSetting` | `RateLimitMiddleware` cost below 1 |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | RL 8300–8399 |

## Compatibility

The 33 public types tagged `@api` are covered: within 4.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); nothing
is in `require-dev`.

```bash
composer install   # the runtime dependencies
kcode init         # the toolchain pinned in devkit.php, into .kcode/
composer check     # every gate: style, static analysis, complexity, tests, mutation
composer test      # the test suites
composer mutation  # mutation testing
composer security  # Composer audit and the secret scan
composer perf-cachegrind  # instruction lanes of attempt() and of the middleware (needs Valgrind)
composer sbom      # CycloneDX SBOM
```

An API checks a quota for every request it serves, so `composer
perf-cachegrind` keeps the speed of `RateLimiter::attempt()` and of the PSR-15
middleware: it counts the instructions of the lanes in
[tools/quality](tools/quality), with OPcache and with the JIT, and fails when
one grows more than 1% over the baseline committed in
`tools/quality/devkit-instructions.json` (KaririCode Specification 4.8.1
§13.4). With Devkit 1.9.0, run it with `opcache.file_update_protection=0` in
a file of `PHP_INI_SCAN_DIR`, or the first lane can count about 240,000
instructions more ([ADR-010](docs/adr/ADR-010-specification-4-8-1.md)).

## Documentation

- [SPEC-001: kariricode/rate-limiter 4.0.0](docs/spec/SPEC-001-rate-limiter.md)
- [Architecture decision records](docs/adr) (10)
- [QD-V480-COMPLIANCE: kariricode/rate-limiter](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/rate-limiter](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/rate-limiter 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\RateLimiter — Documentation](docs/README.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/rate-limiter/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
