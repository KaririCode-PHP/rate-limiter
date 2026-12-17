<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\ConfigurationException as ConfigurationFailure;
use KaririCode\Exception\NotFoundException;
use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\ValidationException as ValidationFailure;
use KaririCode\RateLimiter\Exception\ConfigurationException;
use KaririCode\RateLimiter\Exception\RlCode;
use KaririCode\RateLimiter\Exception\StoreUnavailableException;
use KaririCode\RateLimiter\Exception\UnknownLimiterException;
use KaririCode\RateLimiter\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every exception carries its RlCode case, belongs to exactly one family of
 * kariricode/contract through the kariricode/exception bases, and starts its
 * message with the code (Spec V4.3.3 §8.4, ADR-009).
 */
final class ExceptionFamiliesTest extends TestCase
{
    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];

    /**
     * Factories run inside the test, not in the provider, so mutation testing
     * measures them.
     *
     * @return iterable<string, array{RlCode, \Closure(): \Throwable, class-string|list<class-string>}>
     */
    public static function exceptions(): iterable
    {
        $cause = new \RuntimeException('Connection refused');

        yield 'invalidCost' => [RlCode::InvalidCost, static fn(): \Throwable => ValidationException::invalidCost(), Validation::class];
        yield 'costAboveCapacity' => [RlCode::CostAboveCapacity, static fn(): \Throwable => ValidationException::costAboveCapacity(), Validation::class];
        yield 'invalidDecision' => [RlCode::InvalidDecision, static fn(): \Throwable => ValidationException::invalidDecision(), Validation::class];
        yield 'unreachable' => [RlCode::StoreUnreachable, static fn(): \Throwable => StoreUnavailableException::unreachable($cause), Runtime::class];
        yield 'commandRejected' => [RlCode::CommandRejected, static fn(): \Throwable => StoreUnavailableException::commandRejected('OOM command not allowed'), Runtime::class];
        yield 'malformedReply' => [RlCode::MalformedReply, static fn(): \Throwable => StoreUnavailableException::malformedReply(), Runtime::class];
        yield 'notRegistered' => [RlCode::UnknownLimiter, static fn(): \Throwable => UnknownLimiterException::notRegistered(), [NotFound::class, Configuration::class]];
        yield 'invalidQuota' => [RlCode::InvalidQuota, static fn(): \Throwable => ConfigurationException::invalidQuota('limit'), Configuration::class];
        yield 'invalidScaleFactor' => [RlCode::InvalidScaleFactor, static fn(): \Throwable => ConfigurationException::invalidScaleFactor(), Configuration::class];
        yield 'invalidName' => [RlCode::InvalidName, static fn(): \Throwable => ConfigurationException::invalidName('limiter name'), Configuration::class];
        yield 'invalidTiers' => [RlCode::InvalidTiers, static fn(): \Throwable => ConfigurationException::invalidTiers(), Configuration::class];
        yield 'weakSecret' => [RlCode::WeakSecret, static fn(): \Throwable => ConfigurationException::weakSecret(32), Configuration::class];
        yield 'invalidFloor' => [RlCode::InvalidFloor, static fn(): \Throwable => ConfigurationException::invalidFloor(), Configuration::class];
        yield 'invalidWindow' => [RlCode::InvalidWindow, static fn(): \Throwable => ConfigurationException::invalidWindow(), Configuration::class];
        yield 'invalidCostSetting' => [RlCode::InvalidCostSetting, static fn(): \Throwable => ConfigurationException::invalidCostSetting(), Configuration::class];
    }

    /**
     * @param \Closure(): \Throwable                   $make
     * @param class-string|list<class-string> $family
     */
    #[DataProvider('exceptions')]
    #[Test]
    public function carriesItsCodeAndBelongsToOneFamily(RlCode $code, \Closure $make, string|array $family): void
    {
        $error = $make();
        $families = array_values(array_filter(self::FAMILIES, static fn(string $candidate): bool => $error instanceof $candidate));
        $errorCode = match (true) {
            $error instanceof ValidationFailure, $error instanceof RuntimeException, $error instanceof NotFoundException, $error instanceof ConfigurationFailure => $error->errorCode,
            default => null,
        };

        self::assertSame($code, $errorCode);
        self::assertSame($code->value, $error->getCode());
        // UnknownLimiterException keeps NotFound beside Configuration until 5.0.0 (ADR-010).
        self::assertSame((array) $family, $families);
        self::assertStringStartsWith(sprintf('[RL_%d] ', $code->value), $error->getMessage());
    }

    /**
     * @return iterable<string, array{\Closure(): ConfigurationException, string, ?int}>
     */
    public static function configurationData(): iterable
    {
        yield 'quota' => [static fn(): ConfigurationException => ConfigurationException::invalidQuota('burst'), 'burst', 1];
        yield 'scale factor' => [static fn(): ConfigurationException => ConfigurationException::invalidScaleFactor(), 'scale factor', null];
        yield 'name' => [static fn(): ConfigurationException => ConfigurationException::invalidName('header policy name'), 'header policy name', null];
        yield 'tiers' => [static fn(): ConfigurationException => ConfigurationException::invalidTiers(), 'fallback tier', null];
        yield 'secret' => [static fn(): ConfigurationException => ConfigurationException::weakSecret(32), 'secret', 32];
        yield 'floor' => [static fn(): ConfigurationException => ConfigurationException::invalidFloor(), 'floor', null];
        yield 'window' => [static fn(): ConfigurationException => ConfigurationException::invalidWindow(), 'window', 1];
        yield 'cost' => [static fn(): ConfigurationException => ConfigurationException::invalidCostSetting(), 'cost', 1];
    }

    /** @param \Closure(): ConfigurationException $make */
    #[DataProvider('configurationData')]
    #[Test]
    public function aConfigurationFailureNamesItsSettingAsData(\Closure $make, string $setting, ?int $minimum): void
    {
        $failure = $make();

        self::assertSame([$setting, $minimum], [$failure->setting, $failure->minimum]);
    }

    #[Test]
    public function anUnknownLimiterKeepsTheNameAsData(): void
    {
        self::assertSame(['admin', null], [UnknownLimiterException::notRegistered('admin')->name, UnknownLimiterException::notRegistered()->name]);
        self::assertStringNotContainsString('admin', UnknownLimiterException::notRegistered('admin')->getMessage());
    }

    #[Test]
    public function everyCodeSitsInTheBlockRegisteredForThePrefix(): void
    {
        $block = RlCode::block();

        self::assertSame('RL', RlCode::prefix());
        self::assertSame([8300, 8399], [$block->first, $block->last]);
        self::assertCount(15, RlCode::cases());

        foreach (RlCode::cases() as $case) {
            self::assertTrue($block->contains($case->value), $case->name);
        }
    }

    #[Test]
    public function anUnreachableStoreKeepsTheCauseAndARejectedCommandOnlyItsErrorClass(): void
    {
        $cause = new \RuntimeException('Connection refused');

        self::assertSame($cause, StoreUnavailableException::unreachable($cause)->getPrevious());
        $rejected = StoreUnavailableException::commandRejected('WRONGTYPE Operation against a key holding the wrong kind of value');

        self::assertSame(['[RL_8311] Rate-limit store rejected the command.', 'WRONGTYPE'], [$rejected->getMessage(), $rejected->errorClass]);
    }
}
