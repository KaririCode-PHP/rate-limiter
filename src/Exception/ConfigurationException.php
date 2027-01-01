<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A limiter, quota, policy, secret or HTTP adapter was set up with values it
 * cannot work with; detected at construction, so a misconfigured limiter
 * never reaches production traffic.
 *
 *     8330  invalidQuota        Quota with a limit, period or burst below 1
 *     8331  invalidScaleFactor  Quota::scaled() with a factor that is not finite and above 0
 *     8332  invalidName         limiter or header policy name outside [a-z0-9][a-z0-9_-]{0,63}
 *     8333  invalidTiers        TieredQuota whose fallback is not a defined tier
 *     8334  weakSecret          KeySecret shorter than 32 bytes
 *     8335  invalidFloor        AdaptiveQuota floor outside (0, 1]
 *     8336  invalidWindow       RateLimitHeaders window below 1 second
 *     8337  invalidCostSetting  RateLimitMiddleware cost below 1
 *
 * Preconditions: operators fix it, callers cannot. Messages name the setting
 * and the rule, never the rejected value (E-047); the setting and its least
 * value are typed data (Specification 4.8.1 §8.4). The class carries eight
 * codes until 5.0.0 gives each rule a class (ADR-010).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Exception\ConfigurationException;
 * use KaririCode\RateLimiter\Exception\RlCode;
 * use KaririCode\RateLimiter\ValueObject\KeySecret;
 *
 * try {
 *     new KeySecret('short');
 *     assert(false);
 * } catch (ConfigurationException $error) {
 *     assert($error->errorCode === RlCode::WeakSecret);
 * }
 * ```
 *
 * References: kariricode/exception ConfigurationException (the contract's
 * Configuration family); Spec V4.3.3 §8.4 and E-047; ADR-007; ADR-009.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationFailure
{
    /** The setting that breaks its rule: a quota field, a name, the secret, the floor, the window or the cost. */
    public private(set) string $setting;

    /** The least value the setting accepts, when its rule is a whole-number floor. */
    public private(set) ?int $minimum = null;

    /** The largest value the setting takes, when that is what it broke. */
    public private(set) ?int $maximum = null;

    private function __construct(RlCode $code, string $message, string $setting)
    {
        parent::__construct(errorCode: $code, message: $message);
        $this->setting = $setting;
    }

    /** @param 'limit'|'period'|'burst' $field */
    public static function quotaTooLarge(string $field, int $maximum): self
    {
        $invalid = new self(code: RlCode::InvalidQuota, message: sprintf('Quota %s times its period in milliseconds must be at most %d.', $field, $maximum), setting: $field);
        $invalid->maximum = $maximum;

        return $invalid;
    }

    public static function invalidQuota(string $field): self
    {
        $invalid = new self(code: RlCode::InvalidQuota, message: sprintf('Quota %s must be at least 1.', $field), setting: $field);
        $invalid->minimum = 1;

        return $invalid;
    }

    public static function invalidScaleFactor(): self
    {
        return new self(code: RlCode::InvalidScaleFactor, message: 'Quota scale factor must be a finite number above 0.', setting: 'scale factor');
    }

    /** @param 'limiter name'|'header policy name' $subject */
    public static function invalidName(string $subject): self
    {
        return new self(
            code: RlCode::InvalidName,
            message: sprintf('Invalid %s: use 1 to 64 characters from [a-z0-9_-], starting with a letter or digit.', $subject),
            setting: $subject,
        );
    }

    public static function invalidTiers(): self
    {
        return new self(code: RlCode::InvalidTiers, message: 'Tier map: the fallback must be one of the defined tiers.', setting: 'fallback tier');
    }

    public static function weakSecret(int $minimumBytes): self
    {
        $weak = new self(code: RlCode::WeakSecret, message: sprintf('Key secret must be at least %d bytes.', $minimumBytes), setting: 'secret');
        $weak->minimum = $minimumBytes;

        return $weak;
    }

    public static function invalidFloor(): self
    {
        return new self(code: RlCode::InvalidFloor, message: 'Adaptive quota floor must be above 0 and at most 1.', setting: 'floor');
    }

    public static function invalidWindow(): self
    {
        $invalid = new self(code: RlCode::InvalidWindow, message: 'Rate-limit window must be at least 1 second.', setting: 'window');
        $invalid->minimum = 1;

        return $invalid;
    }

    public static function invalidCostSetting(): self
    {
        $invalid = new self(code: RlCode::InvalidCostSetting, message: 'Middleware cost must be at least 1.', setting: 'cost');
        $invalid->minimum = 1;

        return $invalid;
    }
}
