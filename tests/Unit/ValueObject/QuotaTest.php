<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Tests\Unit\ValueObject;

use KaririCode\RateLimiter\Exception\ConfigurationException;
use KaririCode\RateLimiter\Exception\RlCode;
use KaririCode\RateLimiter\ValueObject\Quota;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuotaTest extends TestCase
{
    #[Test]
    public function namedConstructorsNormaliseToMilliseconds(): void
    {
        $quota = Quota::perMinute(10);

        self::assertSame(10, $quota->limit);
        self::assertSame(60_000, $quota->periodMs);
        self::assertSame(10, $quota->burst);
        self::assertSame(60, $quota->periodSeconds());
        self::assertSame(3, Quota::perSecond(5, burst: 3)->burst);
        self::assertSame(86_400_000, Quota::perDay(1)->periodMs);
    }

    /** @return iterable<string, array{int, int, ?int}> */
    public static function invalidQuotas(): iterable
    {
        yield 'zero limit' => [0, 60, null];
        yield 'zero period' => [10, 0, null];
        yield 'zero burst' => [10, 60, 0];
    }

    #[DataProvider('invalidQuotas')]
    #[Test]
    public function rejectsNonPositiveValues(int $limit, int $periodSeconds, ?int $burst): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(RlCode::InvalidQuota->value);

        Quota::of(limit: $limit, periodSeconds: $periodSeconds, burst: $burst);
    }

    #[Test]
    public function scalingFloorsAndNeverDropsBelowOne(): void
    {
        $scaled = Quota::perMinute(10, burst: 4)->scaled(0.25);

        self::assertSame(2, $scaled->limit);
        self::assertSame(1, $scaled->burst);
        self::assertSame(60_000, $scaled->periodMs);
        self::assertSame(1, Quota::perMinute(3)->scaled(0.01)->limit);
    }

    #[Test]
    public function everyNamedPeriodIsExact(): void
    {
        self::assertSame(1_000, Quota::perSecond(1)->periodMs);
        self::assertSame(3_600_000, Quota::perHour(1)->periodMs);
        self::assertSame(86_400, Quota::perDay(1)->periodSeconds());
        self::assertSame(900, Quota::of(5, 900)->periodSeconds());
    }

    #[Test]
    public function rejectionNamesTheOffendingField(): void
    {
        $this->expectExceptionMessage('[RL_8330] Quota limit must be at least 1.');

        Quota::of(limit: 0, periodSeconds: 60, burst: 5);
    }

    #[Test]
    public function scalingFloorsTheBurstToo(): void
    {
        $scaled = Quota::perMinute(10, burst: 5)->scaled(0.5);

        self::assertSame(5, $scaled->limit);
        self::assertSame(2, $scaled->burst);
        self::assertSame(1, Quota::perMinute(3, burst: 3)->scaled(0.01)->burst);
    }

    #[Test]
    public function scalingRejectsZero(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(RlCode::InvalidScaleFactor->value);

        Quota::perMinute(10)->scaled(0.0);
    }

    #[Test]
    public function scalingRejectsNonFiniteFactors(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('[RL_8331] Quota scale factor must be a finite number above 0.');

        Quota::perMinute(10)->scaled(NAN);
    }

    /** @return iterable<string, array{int, int, ?int, string}> */
    public static function quotasTooLargeToCount(): iterable
    {
        yield 'the largest integer as a limit' => [PHP_INT_MAX, 1, null, 'limit'];
        yield 'the largest integer as a period' => [1, PHP_INT_MAX, null, 'limit'];
        yield 'the largest integer as a burst' => [1, 1, PHP_INT_MAX, 'burst'];
        yield 'one above the limit of a second' => [1_000_000_000_000_001, 1, null, 'limit'];
        yield 'a product above the bound' => [11_574_074_075, 86_400, null, 'limit'];
    }

    #[DataProvider('quotasTooLargeToCount')]
    #[Test]
    public function aQuotaBeyondTheIntegersIsRefusedWithTheLargestProduct(int $limit, int $periodSeconds, ?int $burst, string $field): void
    {
        try {
            Quota::of(limit: $limit, periodSeconds: $periodSeconds, burst: $burst);
            self::fail('the quota was accepted');
        } catch (ConfigurationException $refused) {
            self::assertSame(RlCode::InvalidQuota->value, $refused->getCode());
            self::assertSame("[RL_8330] Quota {$field} times its period in milliseconds must be at most 1000000000000000000.", $refused->getMessage());
            self::assertSame([$field, Quota::LARGEST_PRODUCT], [$refused->setting, $refused->maximum]);
        }
    }

    #[Test]
    public function theLargestQuotasAreAccepted(): void
    {
        self::assertSame(1_000_000_000_000_000, Quota::perSecond(1_000_000_000_000_000)->limit);
        self::assertSame(11_574_074_074, Quota::perDay(11_574_074_074)->limit);
        self::assertSame(1_000_000_000_000_000_000, Quota::of(1, 1_000_000_000_000_000)->periodMs);
    }

    #[Test]
    public function aScaleThatLeavesTheIntegersIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(RlCode::InvalidQuota->value);

        Quota::perDay(1_000_000)->scaled(1e9);
    }

    #[Test]
    public function aScaledQuotaKnowsTheWholeOne(): void
    {
        $whole = Quota::perMinute(100, burst: 8);

        self::assertNull($whole->nominal);
        self::assertSame($whole, $whole->scaled(0.5)->nominal);
        self::assertSame($whole, $whole->scaled(0.5)->scaled(0.5)->nominal);
    }
}
