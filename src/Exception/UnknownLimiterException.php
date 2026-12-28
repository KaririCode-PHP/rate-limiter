<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Exception\NotFoundException;

/**
 * Lookup of a limiter name that was never registered: a boot configuration
 * error. Callers that may ask for an absent name check has() first.
 *
 * Family: the calling code asked for a limiter its own setup never registered,
 * so only a change of that code fixes it: `Configuration` (Specification 4.8.1
 * §8.4, E-075), which an edge answers as a fault of the server. `NotFound`
 * stays until 5.0.0, so `catch (NotFound)` keeps working (ADR-010).
 *
 *     8320  notRegistered  RateLimiterRegistry::get() of an unregistered name
 *
 * Preconditions: the message does not repeat the requested name (E-047); the
 * name is the typed `$name`.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Core\RateLimiterRegistry;
 * use KaririCode\RateLimiter\Exception\RlCode;
 * use KaririCode\RateLimiter\Exception\UnknownLimiterException;
 *
 * try {
 *     new RateLimiterRegistry()->get('missing');
 *     assert(false);
 * } catch (UnknownLimiterException $error) {
 *     assert($error->errorCode === RlCode::UnknownLimiter && $error->name === 'missing');
 * }
 * ```
 *
 * References: kariricode/exception NotFoundException (the contract's NotFound
 * family); Spec V4.3.3 E-036 and E-047; ADR-009.
 *
 * @api
 */
final class UnknownLimiterException extends NotFoundException implements Configuration
{
    /** The name that was asked for, when the caller passed it. */
    public private(set) ?string $name = null;

    private function __construct()
    {
        parent::__construct(
            errorCode: RlCode::UnknownLimiter,
            message: 'No rate limiter is registered under the requested name.',
        );
    }

    public static function notRegistered(?string $name = null): self
    {
        $missing = new self();
        $missing->name = $name;

        return $missing;
    }
}
