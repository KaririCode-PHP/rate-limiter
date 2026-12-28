<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Contract;

use KaririCode\RateLimiter\Exception\StoreUnavailableException;
use KaririCode\RateLimiter\ValueObject\Quota;
use KaririCode\RateLimiter\ValueObject\RateLimitResult;

/**
 * Runs an Algorithm atomically over state that every process shares, so a
 * decision holds across PHP-FPM workers and servers.
 *
 * Preconditions: $key is a storage key built by RateLimiter
 * (`rl:{name}:{algorithm}:{digest}`); $cost is 0 (peek) or between 1 and the
 * algorithm's capacity.
 *
 * Thread-safety: as safe as the backend connection; see each store.
 *
 * Side effects: evaluate() writes the key's state when units are consumed;
 * clear() deletes it.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Core\Algorithm\FixedWindow;
 * use KaririCode\RateLimiter\Core\Store\InMemoryStore;
 * use KaririCode\RateLimiter\Core\SystemClock;
 * use KaririCode\RateLimiter\ValueObject\Quota;
 *
 * $store = new InMemoryStore(new SystemClock());
 * $result = $store->evaluate(key: 'synthetic-key', algorithm: new FixedWindow(), quota: Quota::perDay(2), cost: 1);
 * assert($result->allowed && $result->remaining === 1);
 * $store->clear('synthetic-key');
 * assert($store->count() === 0);
 * ```
 *
 * References: ADR-002; SPEC-001 §5.
 *
 * @api
 */
interface RateLimitStore
{
    /** @throws StoreUnavailableException when the backend cannot answer */
    public function evaluate(string $key, Algorithm $algorithm, Quota $quota, int $cost): RateLimitResult;

    /** @throws StoreUnavailableException when the backend cannot answer */
    public function clear(string $key): void;
}
