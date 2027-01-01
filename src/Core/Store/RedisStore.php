<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Core\Store;

use KaririCode\RateLimiter\Contract\Algorithm;
use KaririCode\RateLimiter\Contract\RateLimitStore;
use KaririCode\RateLimiter\Exception\StoreUnavailableException;
use KaririCode\RateLimiter\ValueObject\Quota;
use KaririCode\RateLimiter\ValueObject\RateLimitResult;

/**
 * Shared, atomic store over phpredis: each decision is one script over one
 * key, timed by Redis TIME, so every application node agrees and Redis
 * Cluster routing stays valid (ADR-002).
 *
 * Preconditions: ext-redis >= 6.0, Redis >= 5.0, and a connection without
 * OPT_SERIALIZER. Scripts run with EVALSHA and are reloaded with EVAL on
 * NOSCRIPT, since Redis empties its script cache on restart and failover.
 * phpredis reports command errors as a false reply plus getLastError(), and
 * connection failures as RedisException; both become
 * StoreUnavailableException.
 *
 * Thread-safety: a \Redis connection must not be shared by concurrent
 * coroutines; on level-2 runtimes build one store per borrowed connection.
 *
 * Side effects: network round trips to Redis; evaluate() writes the key when
 * units are consumed (and the sliding log prunes on every call); clear()
 * deletes the key.
 *
 * Example:
 * ```php
 * // illustrative — requires ext-redis and a disposable local Redis server.
 * use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
 * use KaririCode\RateLimiter\Core\Store\RedisStore;
 * use KaririCode\RateLimiter\ValueObject\Quota;
 *
 * $redis = new \Redis();
 * $redis->connect('127.0.0.1', 6379);
 * $store = new RedisStore($redis);
 * $key = 'example:' . bin2hex(random_bytes(16));
 * try {
 *     $result = $store->evaluate(key: $key, algorithm: new TokenBucket(), quota: Quota::perMinute(2), cost: 1);
 *     assert($result->allowed && $result->remaining === 1);
 * } finally {
 *     $store->clear($key);
 *     $redis->close();
 * }
 * ```
 *
 * References: Redis documentation (Scripting with Lua, EVAL); ADR-002; SPEC-001 §5.2.
 *
 * @api
 */
final readonly class RedisStore implements RateLimitStore
{
    public function __construct(private \Redis $redis) {}

    #[\Override]
    public function evaluate(string $key, Algorithm $algorithm, Quota $quota, int $cost): RateLimitResult
    {
        [$allowed, $remaining, $retryAfterMs, $resetAfterMs] = $this->run(
            $algorithm->script(),
            [$key, ...$algorithm->arguments($quota, $cost)],
        );
        $limit = $algorithm->capacity($quota);
        $remaining = max(0, min($remaining, $limit));

        return $allowed === 1
            ? RateLimitResult::allowed(limit: $limit, remaining: $remaining, resetAfterMs: $resetAfterMs)
            : RateLimitResult::denied(
                limit: $limit,
                remaining: $remaining,
                retryAfterMs: $retryAfterMs,
                resetAfterMs: $resetAfterMs,
            );
    }

    #[\Override]
    public function clear(string $key): void
    {
        try {
            $deleted = $this->redis->del($key);
        } catch (\RedisException $failure) {
            throw StoreUnavailableException::unreachable($failure);
        }

        if (self::isRefusal($deleted)) {
            $this->reject();
        }
    }

    /**
     * @param list<int|string> $arguments KEYS[1] followed by ARGV
     *
     * @return array{int, int, int, int} allowed, remaining, retryAfterMs, resetAfterMs
     */
    private function run(string $script, array $arguments): array
    {
        try {
            $reply = self::reply($this->redis->evalSha(sha1: sha1($script), args: $arguments, num_keys: 1));
            if ($reply === null && str_starts_with((string) $this->redis->getLastError(), 'NOSCRIPT')) {
                $this->redis->clearLastError();
                $reply = self::reply($this->redis->eval(script: $script, args: $arguments, num_keys: 1));
            }
            if ($reply === null) {
                $this->reject();
            }
        } catch (\RedisException $failure) {
            throw StoreUnavailableException::unreachable($failure);
        }

        return $reply;
    }

    /** phpredis throws for some errors of Redis and answers false for the others, such as a command the server does not know. */
    private static function isRefusal(mixed $reply): bool
    {
        return $reply === false;
    }

    private function reject(): never
    {
        $error = (string) $this->redis->getLastError();
        $this->redis->clearLastError();

        throw StoreUnavailableException::commandRejected($error);
    }

    /**
     * Validates a script reply; null stands for phpredis' false, which means
     * Redis answered with an error (read it from getLastError()).
     *
     * @return array{int, int, int, int}|null
     */
    private static function reply(mixed $reply): ?array
    {
        if ($reply === false) {
            return null;
        }
        if (!is_array($reply) || !array_is_list($reply) || count($reply) !== 4) {
            throw StoreUnavailableException::malformedReply();
        }

        return [self::integer($reply[0]), self::integer($reply[1]), self::integer($reply[2]), self::integer($reply[3])];
    }

    private static function integer(mixed $value): int
    {
        return is_int($value) ? $value : throw StoreUnavailableException::malformedReply();
    }
}
