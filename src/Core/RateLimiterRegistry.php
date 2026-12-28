<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Core;

use KaririCode\Contract\Resilience\RateLimiter as RateLimiterContract;
use KaririCode\RateLimiter\Exception\UnknownLimiterException;

/**
 * Immutable name-to-limiter map, built once at boot and shared through the
 * container, so application code asks for a policy by name ("login", "api")
 * instead of wiring limiters by hand.
 *
 * Preconditions: built with named arguments; positional arguments would be
 * registered under 0, 1, 2...
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
 * use KaririCode\RateLimiter\Core\Policy\FixedQuota;
 * use KaririCode\RateLimiter\Core\RateLimiter;
 * use KaririCode\RateLimiter\Core\Store\InMemoryStore;
 * use KaririCode\RateLimiter\Core\SystemClock;
 * use KaririCode\RateLimiter\ValueObject\KeySecret;
 * use KaririCode\RateLimiter\ValueObject\Quota;
 * use KaririCode\RateLimiter\Core\RateLimiterRegistry;
 *
 * $limiter = new RateLimiter(name: 'api', algorithm: new TokenBucket(), quotas: new FixedQuota(Quota::perDay(1)), store: new InMemoryStore(new SystemClock()), secret: new KeySecret(random_bytes(32)));
 * $registry = new RateLimiterRegistry(api: $limiter);
 * assert($registry->has('api') && !$registry->has('missing'));
 * assert($registry->get('api')->attempt('account')->allowed);
 * ```
 *
 * References: Spec V4.3.3 E-036 (get() throws NotFound, has() avoids it); SPEC-001 §3.
 *
 * @api
 */
final readonly class RateLimiterRegistry
{
    /** @var array<int|string, RateLimiterContract> */
    private array $limiters;

    public function __construct(RateLimiterContract ...$limiters)
    {
        $this->limiters = $limiters;
    }

    /** @throws UnknownLimiterException 8320 when no limiter has that name */
    public function get(string $name): RateLimiterContract
    {
        return $this->limiters[$name] ?? throw UnknownLimiterException::notRegistered($name);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->limiters);
    }
}
