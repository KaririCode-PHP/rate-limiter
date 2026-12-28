<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The store could not produce an answer. RateLimiter turns it into a decision
 * through its FailureMode, so it escapes only from reset(), where pretending
 * the quota was restored would be a silent lie.
 *
 *     8310  unreachable      connection error or timeout (previous: the RedisException)
 *     8311  commandRejected  Redis answered with an error reply
 *     8312  malformedReply   the script reply was not four integers
 *
 * Preconditions: commandRejected() keeps only the error class Redis puts first
 * (WRONGTYPE, OOM, READONLY...), as the typed `$errorClass`; the rest of a
 * Redis error can name keys or hosts (E-047), and no part of it reaches the
 * message (Specification 4.8.1 §8.4; ADR-010). The class carries three codes
 * until 5.0.0 gives each failure a class.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Exception\RlCode;
 * use KaririCode\RateLimiter\Exception\StoreUnavailableException;
 *
 * $cause = new \RuntimeException('synthetic failure');
 * $error = StoreUnavailableException::unreachable($cause);
 * assert($error->errorCode === RlCode::StoreUnreachable && $error->getPrevious() === $cause);
 * ```
 *
 * References: kariricode/exception RuntimeException (the contract's Runtime
 * family); kariricode/contract Resilience\RateLimiter::reset(); ADR-002;
 * ADR-003; ADR-009.
 *
 * @api
 */
final class StoreUnavailableException extends RuntimeException
{
    /** The error class of a rejected command (WRONGTYPE, OOM, NOSCRIPT...), or "unknown error". */
    public private(set) ?string $errorClass = null;

    private function __construct(RlCode $code, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function unreachable(\Throwable $previous): self
    {
        return new self(code: RlCode::StoreUnreachable, message: 'Rate-limit store is unreachable.', previous: $previous);
    }

    /**
     * Keeps only the Redis error code, never the reply text. Redis 7 starts
     * the reply with it ("WRONGTYPE …, on @user_script:1."); Redis 5 and 6
     * wrap it ("ERR Error running script (…): @user_script:1: WRONGTYPE …").
     */
    public static function commandRejected(string $error): self
    {
        $kind = match (true) {
            preg_match('/@user_script:\d+:\s+([A-Z]{2,24})\b/', $error, $inner) === 1 => $inner[1],
            preg_match('/^[A-Z]{2,24}(?=\s|$)/', $error, $outer) === 1 => $outer[0],
            default => 'unknown error',
        };

        $rejected = new self(RlCode::CommandRejected, 'Rate-limit store rejected the command.');
        $rejected->errorClass = $kind;

        return $rejected;
    }

    public static function malformedReply(): self
    {
        return new self(RlCode::MalformedReply, 'Rate-limit store returned a malformed reply.');
    }
}
