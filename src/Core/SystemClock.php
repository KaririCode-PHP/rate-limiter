<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Core;

use Psr\Clock\ClockInterface;

/**
 * Wall clock for InMemoryStore outside tests; RedisStore never needs it,
 * because its scripts read Redis TIME (ADR-002).
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the system clock.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Core\SystemClock;
 *
 * $clock = new SystemClock();
 * assert($clock->now() instanceof \DateTimeImmutable);
 * ```
 *
 * References: PSR-20; ADR-002.
 *
 * @api
 */
final readonly class SystemClock implements ClockInterface
{
    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
