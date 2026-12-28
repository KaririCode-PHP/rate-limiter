<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Exception;

use KaririCode\Exception\ValidationException as ValidationFailure;

/**
 * The caller asked for something no amount of waiting can admit, or built a
 * decision that cannot exist; only changing the call resolves it.
 *
 *     8300  invalidCost        attempt() with a cost below 1
 *     8301  costAboveCapacity  a cost above the limiter's capacity (pair: RateLimiter::capacityFor())
 *     8302  invalidDecision    RateLimitResult values outside its invariants
 *
 * Preconditions: messages state the broken rule and never repeat the rejected
 * value (E-047); the cost and the capacity of costAboveCapacity() are typed
 * data. invalidCost() and invalidDecision() are misuse, a fault of the calling
 * code (Specification 4.8.1 §8.4, E-075): 5.0.0 moves them to `Configuration`,
 * with a class for each failure (ADR-010).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * use KaririCode\RateLimiter\Exception\RlCode;
 * use KaririCode\RateLimiter\Exception\ValidationException;
 *
 * $error = ValidationException::costAboveCapacity(cost: 3, capacity: 2);
 * assert($error->errorCode === RlCode::CostAboveCapacity && $error->cost === 3);
 * ```
 *
 * References: kariricode/exception ValidationException (the contract's
 * Validation family); Spec V4.3.3 §8.4, E-034 and E-047; ADR-007; ADR-009.
 *
 * @api
 */
final class ValidationException extends ValidationFailure
{
    /** The cost asked for, when it is above the capacity. */
    public private(set) ?int $cost = null;

    /** The capacity of the limiter for the key, when the cost is above it. */
    public private(set) ?int $capacity = null;

    private function __construct(RlCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidCost(): self
    {
        return new self(RlCode::InvalidCost, 'Cost must be at least 1.');
    }

    public static function costAboveCapacity(?int $cost = null, ?int $capacity = null): self
    {
        $refused = new self(RlCode::CostAboveCapacity, "Cost exceeds the limiter's capacity, so it can never be admitted.");
        $refused->cost = $cost;
        $refused->capacity = $capacity;

        return $refused;
    }

    public static function invalidDecision(): self
    {
        return new self(RlCode::InvalidDecision, 'A decision needs limit >= 1, 0 <= remaining <= limit and a reset time >= 0.');
    }
}
