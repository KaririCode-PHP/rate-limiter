<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\ValueObject;

/**
 * What Algorithm::evaluate() decided, in milliseconds, together with the
 * state a store persists when units were consumed and the TTL after which
 * that state answers exactly like a fresh key.
 *
 * Preconditions: remaining and every time are >= 0; whenever units were
 * consumed, ttlMs equals resetAfterMs + 1000 (AlgorithmContractTest).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\ValueObject\Evaluation;
 *
 * $evaluation = new Evaluation(allowed: true, remaining: 1, retryAfterMs: 0, resetAfterMs: 1000, state: [], ttlMs: 1000);
 * assert($evaluation->result(2)->allowed && $evaluation->result(2)->remaining === 1);
 * ```
 *
 * References: ADR-001; SPEC-001 §4.
 *
 * @api
 */
final readonly class Evaluation
{
    /** @param array<string, int|float|list<int>> $state */
    public function __construct(
        public bool $allowed,
        public int $remaining,
        public int $retryAfterMs,
        public int $resetAfterMs,
        public array $state,
        public int $ttlMs,
    ) {}

    public function result(int $limit): RateLimitResult
    {
        $remaining = min($this->remaining, $limit);

        return $this->allowed
            ? RateLimitResult::allowed(limit: $limit, remaining: $remaining, resetAfterMs: $this->resetAfterMs)
            : RateLimitResult::denied(
                limit: $limit,
                remaining: $remaining,
                retryAfterMs: $this->retryAfterMs,
                resetAfterMs: $this->resetAfterMs,
            );
    }
}
