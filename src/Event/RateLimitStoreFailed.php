<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Event;

use KaririCode\RateLimiter\Enum\FailureMode;

/**
 * Record of a decision made by FailureMode because the store could not
 * answer; operators alert on it, since every fail-closed limiter is denying
 * while it repeats.
 *
 * Preconditions: carries the exception class and code only; messages can
 * hold backend details.
 *
 * Thread-safety: immutable; dispatched synchronously before the matching
 * RateLimitEvaluated.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Enum\FailureMode;
 * use KaririCode\RateLimiter\Event\RateLimitStoreFailed;
 * use KaririCode\RateLimiter\Exception\RlCode;
 *
 * $event = new RateLimitStoreFailed(limiter: 'api', mode: FailureMode::FailClosed, failure: 'StoreUnavailableException', code: RlCode::StoreUnreachable->value);
 * assert($event->mode === FailureMode::FailClosed && $event->code === 8310);
 * ```
 *
 * References: ADR-003; SPEC-001 §10.
 *
 * @api
 */
final readonly class RateLimitStoreFailed
{
    public function __construct(
        public string $limiter,
        public FailureMode $mode,
        public string $failure,
        public int $code,
    ) {}
}
