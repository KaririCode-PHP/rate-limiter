<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\ValueObject;

use KaririCode\RateLimiter\Exception\ConfigurationException;

/**
 * Application secret that keys every digest of a caller key with HMAC-SHA-256
 * (RFC 2104), so neither a storage key nor an event digest can be reversed by
 * hashing candidate keys; unkeyed, an IPv4 address or a CPF falls to brute
 * force because there are too few of them (ADR-005).
 *
 * Preconditions: at least 32 bytes, the same in every process that shares a
 * store; rotating it starts every key from a full quota.
 *
 * Thread-safety: immutable. The value lives in a SensitiveParameterValue:
 * var_dump(), print_r(), var_export(), JSON and stack traces never show it,
 * and serialize() refuses the object.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\ValueObject\KeySecret;
 *
 * $secret = new KeySecret(random_bytes(32));
 * $digest = $secret->digest('account');
 * assert(strlen($digest) === 64 && $digest === $secret->digest('account'));
 * assert($digest !== $secret->digest('another-account'));
 * ```
 *
 * References: RFC 2104 §3; ADR-005.
 *
 * @api
 */
final readonly class KeySecret
{
    /** RFC 2104 §3: keys shorter than the hash output (32 bytes) are strongly discouraged. */
    public const int MIN_BYTES = 32;

    private \SensitiveParameterValue $secret;

    /** @throws ConfigurationException 8334 when the secret is shorter than MIN_BYTES */
    public function __construct(#[\SensitiveParameter] string $secret)
    {
        if (strlen($secret) < self::MIN_BYTES) {
            throw ConfigurationException::weakSecret(self::MIN_BYTES);
        }

        $this->secret = new \SensitiveParameterValue($secret);
    }

    /** Lower-case hex HMAC-SHA-256 of $key: 64 characters. */
    public function digest(string $key): string
    {
        /** @var string $secret the constructor wraps a string only; SensitiveParameterValue::getValue() returns mixed, and neither PHPStan nor Psalm can carry the type it wraps (E-077) */
        $secret = $this->secret->getValue();

        return hash_hmac('sha256', $key, $secret);
    }
}
