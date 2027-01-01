<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\ValueObject;

use KaririCode\RateLimiter\Exception\ConfigurationException;

/**
 * Admission budget: $limit units per period, with bursts of up to $burst
 * units for the bucket algorithms (the window algorithms cap at $limit).
 *
 * Preconditions: every value is at least 1; the period is given in whole
 * seconds and kept in milliseconds.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\ValueObject\Quota;
 *
 * $quota = Quota::perMinute(600, burst: 60);
 * assert($quota->limit === 600 && $quota->burst === 60 && $quota->periodSeconds() === 60);
 * ```
 *
 * References: SPEC-001 §2 and §7.
 *
 * @api
 */
final readonly class Quota
{
    /**
     * The largest product of the limit or the burst with the period in milliseconds.
     * Every time and count of the algorithms stays far inside the integers below it.
     */
    public const int LARGEST_PRODUCT = 1_000_000_000_000_000_000;

    /** @param ?self $nominal the quota that scaled() started from; null for one that was not scaled */
    private function __construct(
        public int $limit,
        public int $periodMs,
        public int $burst,
        public ?self $nominal = null,
    ) {}

    /** @throws ConfigurationException 8330 when a value is below 1, or the limit or burst times the period in milliseconds is above LARGEST_PRODUCT */
    public static function of(int $limit, int $periodSeconds, ?int $burst = null): self
    {
        $burst ??= $limit;

        return match (true) {
            $limit < 1 => throw ConfigurationException::invalidQuota('limit'),
            $periodSeconds < 1 => throw ConfigurationException::invalidQuota('period'),
            $burst < 1 => throw ConfigurationException::invalidQuota('burst'),
            max($limit, $burst) > self::largestFor($periodSeconds) => throw ConfigurationException::quotaTooLarge($limit >= $burst ? 'limit' : 'burst', self::LARGEST_PRODUCT),
            default => new self(limit: $limit, periodMs: $periodSeconds * 1_000, burst: $burst),
        };
    }

    public static function perSecond(int $limit, ?int $burst = null): self
    {
        return self::of(limit: $limit, periodSeconds: 1, burst: $burst);
    }

    public static function perMinute(int $limit, ?int $burst = null): self
    {
        return self::of(limit: $limit, periodSeconds: 60, burst: $burst);
    }

    public static function perHour(int $limit, ?int $burst = null): self
    {
        return self::of(limit: $limit, periodSeconds: 3_600, burst: $burst);
    }

    public static function perDay(int $limit, ?int $burst = null): self
    {
        return self::of(limit: $limit, periodSeconds: 86_400, burst: $burst);
    }

    /**
     * Same period; limit and burst multiplied by $factor, floored, never below 1.
     *
     * @throws ConfigurationException 8331 when $factor is not a finite number above 0, 8330 when the result is above LARGEST_PRODUCT
     */
    public function scaled(float $factor): self
    {
        if (!is_finite($factor) || $factor <= 0.0) {
            throw ConfigurationException::invalidScaleFactor();
        }

        $limit = floor((float) $this->limit * $factor);
        $burst = floor((float) $this->burst * $factor);

        if (max($limit, $burst) > (float) self::largestFor($this->periodSeconds())) {
            throw ConfigurationException::quotaTooLarge($limit >= $burst ? 'limit' : 'burst', self::LARGEST_PRODUCT);
        }

        return new self(
            limit: max(1, (int) $limit),
            periodMs: $this->periodMs,
            burst: max(1, (int) $burst),
            nominal: $this->nominal ?? $this,
        );
    }

    private static function largestFor(int $periodSeconds): int
    {
        return intdiv(intdiv(self::LARGEST_PRODUCT, 1_000), $periodSeconds);
    }

    public function periodSeconds(): int
    {
        return intdiv($this->periodMs, 1_000);
    }
}
