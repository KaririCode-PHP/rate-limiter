<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Contract;

/**
 * Saturation reading that AdaptiveQuota turns into a smaller quota under load
 * (ARFA P3, level-2 runtimes). Adapt a MAPE-K monitor, such as
 * BudgetedAdaptiveContext, to this port.
 *
 * Preconditions: pressure() is meant to be within [0.0, 1.0]; values outside
 * are clamped and non-finite values count as saturation.
 *
 * Thread-safety: read on every quota resolution; keep it cheap and safe to
 * call concurrently.
 *
 * Side effects: none expected.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Contract\LoadSignal;
 * use KaririCode\RateLimiter\Core\Policy\AdaptiveQuota;
 * use KaririCode\RateLimiter\Core\Policy\FixedQuota;
 * use KaririCode\RateLimiter\ValueObject\Quota;
 *
 * $signal = new class implements LoadSignal {
 *     public function pressure(): float { return 1.0; }
 * };
 * $policy = new AdaptiveQuota(base: new FixedQuota(Quota::perMinute(100)), signal: $signal, floor: 0.25);
 * assert($policy->quotaFor('account')->limit === 25);
 * ```
 *
 * References: ARFA 1.3 P3; SPEC-001 §7.
 *
 * @api
 */
interface LoadSignal
{
    public function pressure(): float;
}
