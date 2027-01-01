<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Tests\Support;

use KaririCode\RateLimiter\Contract\LoadSignal;

/** Test double: a load that the test sets. */
final class AdjustableSignal implements LoadSignal
{
    public function __construct(public float $pressure = 0.0) {}

    public function pressure(): float
    {
        return $this->pressure;
    }
}
