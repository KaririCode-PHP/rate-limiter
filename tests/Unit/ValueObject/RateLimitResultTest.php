<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Tests\Unit\ValueObject;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\RateLimiter\Exception\RlCode;
use KaririCode\RateLimiter\Exception\ValidationException;
use KaririCode\RateLimiter\ValueObject\RateLimitResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RateLimitResultTest extends TestCase
{
    #[Test]
    public function allowedCarriesNoRetryHintAndRoundsResetUp(): void
    {
        $result = RateLimitResult::allowed(limit: 10, remaining: 4, resetAfterMs: 1_001);

        self::assertTrue($result->allowed);
        self::assertSame(0, $result->retryAfter);
        self::assertSame(2, $result->resetAfter);
        self::assertFalse($result->degraded);
    }

    #[Test]
    public function deniedAlwaysCarriesARetryHint(): void
    {
        $result = RateLimitResult::denied(limit: 10, remaining: 0, retryAfterMs: 0, resetAfterMs: 0);

        self::assertFalse($result->allowed);
        self::assertSame(1, $result->retryAfter);
    }

    #[Test]
    public function remainingAboveLimitIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(RlCode::InvalidDecision->value);

        RateLimitResult::allowed(limit: 10, remaining: 11, resetAfterMs: 0);
    }

    #[Test]
    public function deniedIsValidatedToo(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('[RL_8302] A decision needs limit >= 1, 0 <= remaining <= limit and a reset time >= 0.');

        RateLimitResult::denied(limit: 10, remaining: 11, retryAfterMs: 1_000, resetAfterMs: 1_000);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function brokenInvariants(): iterable
    {
        yield 'empty limit' => [0, 0, 0];
        yield 'negative remaining' => [5, -1, 0];
        yield 'remaining above the limit' => [5, 6, 0];
        yield 'negative reset' => [5, 1, -1];
    }

    #[DataProvider('brokenInvariants')]
    #[Test]
    public function everyBrokenInvariantIsRejected(int $limit, int $remaining, int $resetAfterMs): void
    {
        foreach ([
            static fn(): RateLimitResult => RateLimitResult::allowed(limit: $limit, remaining: $remaining, resetAfterMs: $resetAfterMs),
            static fn(): RateLimitResult => RateLimitResult::denied(limit: $limit, remaining: $remaining, retryAfterMs: 1_000, resetAfterMs: $resetAfterMs),
        ] as $build) {
            try {
                $build();
                self::fail('A broken invariant must be rejected.');
            } catch (ValidationException $rejected) {
                self::assertSame(RlCode::InvalidDecision->value, $rejected->getCode());
            }
        }
    }

    #[Test]
    public function theLimitItselfIsAValidRemaining(): void
    {
        self::assertSame(5, RateLimitResult::allowed(limit: 5, remaining: 5, resetAfterMs: 0)->remaining);
        self::assertSame(0, RateLimitResult::denied(limit: 1, remaining: 0, retryAfterMs: 1, resetAfterMs: 0)->remaining);
    }

    #[Test]
    public function zeroMillisecondsIsZeroSeconds(): void
    {
        self::assertSame(0, RateLimitResult::allowed(limit: 1, remaining: 1, resetAfterMs: 0)->resetAfter);
        self::assertSame(1, RateLimitResult::allowed(limit: 1, remaining: 1, resetAfterMs: 1)->resetAfter);
    }

    #[Test]
    public function degradedResultsKeepAUsableLimit(): void
    {
        $open = RateLimitResult::degraded(allowed: true, limit: 0);

        self::assertSame(1, $open->limit);
        self::assertSame(1, RateLimitResult::degraded(allowed: true, limit: 1)->limit);
        self::assertSame(0, $open->retryAfter);
        self::assertSame(1, $open->resetAfter);
        self::assertSame(0, $open->remaining);
    }

    #[Test]
    public function degradedFailClosedDeniesWithARetryHint(): void
    {
        $result = RateLimitResult::degraded(allowed: false, limit: 5);

        self::assertTrue($result->degraded);
        self::assertFalse($result->allowed);
        self::assertSame(1, $result->retryAfter);
    }

    #[Test]
    public function loadsAndImplementsTheEcosystemContract(): void
    {
        // Loading this class at all is the regression test: 3.1 declared hooks
        // on a readonly class, a compile-time error in PHP 8.4.
        self::assertInstanceOf(RateLimitDecision::class, RateLimitResult::allowed(limit: 1, remaining: 0, resetAfterMs: 0));
    }
}
