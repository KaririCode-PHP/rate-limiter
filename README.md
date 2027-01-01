# KaririCode Rate Limiter

[![CI](https://github.com/KaririCode-PHP/rate-limiter/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/rate-limiter/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/rate-limiter)](https://packagist.org/packages/kariricode/rate-limiter)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Atomic, distributed rate limiting: token bucket, GCRA, fixed and sliding windows and a sliding log, run in Redis.

A counter kept in one PHP worker cannot stop a client that reaches ten of them,
and two requests that read and write a shared counter at the same moment can both
pass the limit. This library makes each decision in one atomic Redis script, so
a limit holds across workers and servers. Use it to give an API a quota per
account, slow down password guessing on a login form, sell plans with different
quotas, or pace the calls you make to somebody else's API.

It works in any PHP 8.4 project, without a framework. A shared limit needs Redis;
tests, command-line tools and single-process workers run the same rules in
memory, with no service.

## Contents

- [Overview](#overview)
- [Features](#features)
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

A limiter joins four choices: a name, an algorithm (how units are counted), a
quota policy (how many units a key gets) and a store (where the count lives).
You ask it with `attempt($key)`. The answer is a value, not an exception: allowed
or denied, how much is left and how many seconds to wait. When the store cannot
answer, the limiter denies by default.

| You want to | Use | See |
|---|---|---|
| give each API client a quota that tolerates short bursts | token bucket | [Usage](#usage) |
| limit login, MFA or password-reset attempts exactly | sliding log, with a small limit | [Algorithms](#algorithms) |
| space calls evenly, for example to a partner's API | GCRA with `burst: 1` | [Algorithms](#algorithms) |
| sell plans with different quotas | `TieredQuota` | [Quota policies](#quota-policies) |
| lower the quotas while the system is under load | `AdaptiveQuota` | [Quota policies](#quota-policies) |
| answer `429` with the standard fields from a PSR-15 pipeline | `RateLimitMiddleware` | [HTTP integration](#http-integration) |
| charge more for an expensive operation | `attempt($key, cost: 10)` | [Usage](#usage) |

**Boundaries.** The application chooses the key (an account, an address, a
route), keeps the secret, runs Redis and decides what a denial means outside
HTTP. The limiter does not queue or delay a call: it says when to try again. To
stop calling a dependency that is failing, use
[`kariricode/circuit-breaker`](https://github.com/KaririCode-PHP/circuit-breaker);
to run a repeated request once, use
[`kariricode/idempotency`](https://github.com/KaririCode-PHP/idempotency).

## Features

- **Five algorithms.** Token bucket and GCRA allow a burst and then a steady
  rate; fixed window keeps one counter and may let twice the limit through at a
  window boundary; sliding window removes that jump with an estimate; the sliding
  log is exact and uses memory in proportion to the limit.
  [Algorithms](#algorithms)
- **Four operations.** Consume (`attempt()`, with a cost per call), look without
  consuming (`peek()`), restore the quota (`reset()`) and read the largest cost a
  key can ask for (`capacityFor()`). [Usage](#usage)
- **Two stores, the same rules.** Redis, through ext-redis, is shared and timed
  by the Redis clock. Memory belongs to one process.
  [Stores](#stores)
- **Quotas.** Per second, minute, hour, day or any period, with an optional
  burst. The same quota for all keys, one per plan, or one that shrinks with a
  load signal you supply. [Quota policies](#quota-policies)
- **HTTP.** A PSR-15 middleware for any PSR-7 and PSR-17 implementation. It
  answers `429` with `Retry-After` and an RFC 9457 problem body, and writes the
  `RateLimit` and `RateLimit-Policy` fields of the IETF draft; the older
  `X-RateLimit-*` fields are optional. [HTTP integration](#http-integration)
- **Store failures.** Deny (the default) or allow while Redis is down, chosen for
  each limiter. [Configuration](#configuration)
- **Caller keys stay private.** Account numbers and addresses reach Redis and the events only
  as digests keyed with your secret.
  [ADR-005](docs/adr/ADR-005-keyed-key-digests.md)
- **Events.** One PSR-14 event for each `attempt()` and one for each store
  failure, for metrics, logs and alerts. [Observability](#observability)
- **Named limiters and containers.** A registry holds "api", "login" and the
  others, and a service provider binds it in a container of
  `kariricode/contract`. [Configuration](#configuration)
- **Extension points.** Another algorithm, store, quota policy or load signal is
  a class that implements the matching interface of `src/Contract`.
  [SPEC-001](docs/spec/SPEC-001-rate-limiter.md)

Packages typed against `KaririCode\Contract\Resilience\RateLimiter` accept this
limiter without depending on it. [Ecosystem](#ecosystem)

## Requirements

PHP ^8.4, `kariricode/contract` ^2.11 (the `Resilience` ports, the exception families and the DI interfaces) and `kariricode/exception` ^3.0 (the family bases and the code table). `RedisStore` needs ext-redis ≥ 6.0 and Redis ≥ 5.0 (scripts read `TIME`, which needs effects replication; CI runs the Redis suite on 5.0.14 and 7.4).

## Installation

```bash
composer require kariricode/rate-limiter
```

Every limiter needs a `KeySecret`: at least 32 bytes, the same in every process that shares the store, kept outside the code (e.g. `bin2hex(random_bytes(32))` in the environment). It keys the digests that replace raw keys in Redis and in events.

## Usage

### Local quickstart (no Redis required)

Save this example as `limiter.php` in the Composer project root and run
`php -d zend.assertions=1 -d assert.exception=1 limiter.php`. It uses a
single-process store and an ephemeral key secret. Distributed applications
must use the shared Redis store with a deployment-managed secret.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\Core\SystemClock;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;

$limiter = new RateLimiter(
    name: 'api',
    algorithm: new TokenBucket(),
    quotas: new FixedQuota(Quota::perDay(1)),
    store: new InMemoryStore(new SystemClock()),
    secret: new KeySecret(random_bytes(32)),
);
assert($limiter->attempt('account-42')->allowed);
assert(!$limiter->attempt('account-42')->allowed);
assert(!$limiter->peek('account-42')->allowed);
$limiter->reset('account-42');
assert($limiter->attempt('account-42')->allowed);
echo "Allowed, denied, reset, allowed\n";
```

Expected output: `Allowed, denied, reset, allowed`.

### Distributed Redis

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

$accountId = 'account-42'; // use the authenticated identity in your application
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

- `RedisStore(\Redis)` — atomic across processes and servers; EVALSHA with EVAL fallback; one key per script, as Redis Cluster asks, but the store takes a `\Redis` connection, not `\RedisCluster`. Use a connection without `OPT_SERIALIZER`, and one connection per coroutine on persistent runtimes.
- `InMemoryStore(ClockInterface)` — exact PHP reference for tests, CLI and single-process workers. Not shared: under PHP-FPM every request would start with a full quota. Expired keys are evicted as the map grows, so memory stays within about twice the keys written during one TTL.

## Quota policies

```php
use KaririCode\RateLimiter\Contract\LoadSignal;
use KaririCode\RateLimiter\Core\Policy\AdaptiveQuota;
use KaririCode\RateLimiter\Core\Policy\TieredQuota;
use KaririCode\RateLimiter\ValueObject\Quota;

$plans = new TieredQuota(
    tiers: ['free' => Quota::perHour(100), 'pro' => Quota::perHour(10_000)],
    tierOf: static fn(string $accountId): string => $accountId === 'pro-account' ? 'pro' : 'unknown',
    fallback: 'free',
);

$loadSignal = new class implements LoadSignal {
    public function pressure(): float { return 1.0; }
};
$adaptive = new AdaptiveQuota(base: $plans, signal: $loadSignal, floor: 0.25);
assert($plans->quotaFor('unknown-account')->limit === 100);
assert($adaptive->quotaFor('pro-account')->limit === 2500);
```

Unknown tiers fall back to the tier you name in `fallback`: name the most restrictive one. `AdaptiveQuota` is stateless and reads a `LoadSignal` on every call — ARFA P3, meaningful on level-2 runtimes (Swoole, RoadRunner, FrankenPHP workers).

## HTTP integration

This executable example uses `kariricode/http` for PSR-7/PSR-17. It is
included in development installs; a framework-free consumer may add it
explicitly via `composer require kariricode/http`, or supply another PSR
implementation. The limiter itself remains independent of that implementation.

```php
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Integration\CallableHandler;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\Core\SystemClock;
use KaririCode\RateLimiter\Integration\Http\RateLimitHeaders;
use KaririCode\RateLimiter\Integration\Http\RateLimitMiddleware;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
use Psr\Http\Message\ServerRequestInterface;

$limiter = new RateLimiter(
    name: 'api',
    algorithm: new TokenBucket(),
    quotas: new FixedQuota(Quota::perMinute(1)),
    store: new InMemoryStore(new SystemClock()),
    secret: new KeySecret(random_bytes(32)),
);
$factory = new HttpFactory();
$middleware = new RateLimitMiddleware(
    limiter: $limiter,
    keyOf: static function (ServerRequestInterface $request): string {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($address) ? $address : 'unknown';
    },
    headers: new RateLimitHeaders(policy: 'api', windowSeconds: 60),
    responses: $factory,
    streams: $factory,
);
$handler = new CallableHandler(static fn(): string => 'ok');
$request = new ServerRequest('GET', '/orders', [], null, '1.1', ['REMOTE_ADDR' => '203.0.113.7']);
assert($middleware->process($request, $handler)->getStatusCode() === 200);
assert($middleware->process($request, $handler)->getStatusCode() === 429);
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
// illustrative — requires a deployment-managed Redis connection and key secret.
use KaririCode\RateLimiter\Core\Algorithm\SlidingWindowLog;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\RedisStore;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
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
            onStoreFailure: FailureMode::FailClosed,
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

The provider implements `KaririCode\Contract\DI\ServiceProvider`. `FailureMode::FailClosed` (default) denies while the store is down and is required for security-sensitive limits (authentication, quota enforcement and abuse protection). The existing `FailOpen` option is solely for non-security traffic shaping; it makes no guarantee of a limit during an outage. Both modes report store failures.

## Limits

- Fail-closed by default: while the store is down, limiters answer 429 for everyone, with `Retry-After: 1` ([ADR-003](docs/adr/ADR-003-fail-closed-by-default.md)).
- The Redis connection must not use `OPT_SERIALIZER`: arguments are sent raw ([ADR-002](docs/adr/ADR-002-redis-clock-single-key-noscript.md)).
- `AdaptiveQuota` lowers the capacity too. Under load a `cost` above 1 can exceed it: the request is then refused, with a `Retry-After` of the period or a minute, whichever is shorter. Keep `floor` × the smallest limit or burst at or above the largest cost when such a request must pass under load ([ADR-011](docs/adr/ADR-011-a-reduced-quota-refuses.md)).
- One `attempt()` covers one key: a limit per address and another per account are two calls, not one atomic step ([SPEC-001](docs/spec/SPEC-001-rate-limiter.md) G-07).
- `RedisStore` takes a `\Redis` connection; `\RedisCluster` is not accepted. A key that Redis evicts or loses starts again from a full quota ([ADR-002](docs/adr/ADR-002-redis-clock-single-key-noscript.md)).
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
| `tests` | — | Unit, Integration (Redis), Conformance |
| `tools` | — | instruction lanes, the complexity baseline and the DevKit installer of CI |

Details: [docs/README.md](docs/README.md). Measured results: [docs/quality](docs/quality). Working on the package: [CONTRIBUTING.md](CONTRIBUTING.md). Security policy: [SECURITY.md](SECURITY.md).

## Ecosystem

```text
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
| RL-8330 | `InvalidQuota` | `ConfigurationException` (Configuration) | `invalidQuota` | quota limit, period or burst below 1, or the limit or burst times the period in milliseconds above 10^18 |
| RL-8331 | `InvalidScaleFactor` | `ConfigurationException` (Configuration) | `invalidScaleFactor` | `Quota::scaled()` factor not finite and above 0 |
| RL-8332 | `InvalidName` | `ConfigurationException` (Configuration) | `invalidName` | limiter or header policy name |
| RL-8333 | `InvalidTiers` | `ConfigurationException` (Configuration) | `invalidTiers` | the fallback tier is not defined |
| RL-8334 | `WeakSecret` | `ConfigurationException` (Configuration) | `weakSecret` | `KeySecret` shorter than 32 bytes |
| RL-8335 | `InvalidFloor` | `ConfigurationException` (Configuration) | `invalidFloor` | `AdaptiveQuota` floor outside (0, 1] |
| RL-8336 | `InvalidWindow` | `ConfigurationException` (Configuration) | `invalidWindow` | `RateLimitHeaders` window below 1 second |
| RL-8337 | `InvalidCostSetting` | `ConfigurationException` (Configuration) | `invalidCostSetting` | `RateLimitMiddleware` cost below 1 |

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | RL 8300–8399 |

## Compatibility

The 33 public types tagged `@api` are covered: within 4.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`).
Install once the release that [ci.yml](.github/workflows/ci.yml) pins by version
and SHA-256, then run the commands below. `kariricode/http` is a
development-only dependency for the PSR-7/PSR-17 middleware tests and examples,
not a required runtime HTTP implementation.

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
`tools/quality/devkit-instructions.json` (KaririCode Specification 4.11.0
§13.4). Use the PHP version recorded in that file, and set
`opcache.file_update_protection=0` in a file of `PHP_INI_SCAN_DIR`, or the first
lane can count about 240,000 instructions more
([ADR-010](docs/adr/ADR-010-specification-4-8-1.md)).

## Documentation

- [SPEC-001: kariricode/rate-limiter 4.3.0](docs/spec/SPEC-001-rate-limiter.md)
- [Architecture decision records](docs/adr) (10)
- [QD-V4103-COMPLIANCE: kariricode/rate-limiter](docs/quality/QD-V4103-COMPLIANCE.md)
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
