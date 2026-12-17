<?php

declare(strict_types=1);

/*
 * The workload of the lane rate-limiter-attempt, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an API checks the quota of every
 * request it serves, so RateLimiter::attempt() is on the request path. Devkit
 * passes the number of passes in $argv[1] and counts the instructions of one
 * steady pass. A pass spends one token of each of 1,000 keys of a token bucket
 * (burst 1,000) in an InMemoryStore, under a clock that does not move, so no
 * token comes back; it reads the remaining tokens of every result (E-094),
 * and a run whose total differs from the expected one fails (ADR-010).
 */

use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
use Psr\Clock\ClockInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// limiter, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_KEYS = 1_000;
const LANE_BURST = 1_000;

final readonly class LaneClock implements ClockInterface
{
    private DateTimeImmutable $instant;

    public function __construct()
    {
        $this->instant = new DateTimeImmutable('@1797465600');
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}

$passes = (int) ($argv[1] ?? 1);

$limiter = new RateLimiter(
    name: 'api',
    algorithm: new TokenBucket(),
    quotas: new FixedQuota(Quota::perMinute(600, burst: LANE_BURST)),
    store: new InMemoryStore(new LaneClock()),
    secret: new KeySecret(str_repeat('s', 32)),
);
$keys = [];
for ($index = 0; $index < LANE_KEYS; ++$index) {
    $keys[] = sprintf('account:%04d', $index);
}

$remaining = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($keys as $key) {
        $result = $limiter->attempt($key);
        $remaining += $result->allowed ? $result->remaining : -LANE_BURST;
    }
}

// Pass p leaves LANE_BURST - p - 1 tokens in each key.
$expected = LANE_KEYS * ($passes * LANE_BURST - $passes * ($passes + 1) / 2);
if ($remaining !== (int) $expected) {
    fwrite(STDERR, sprintf("The lane read %d remaining tokens in %d passes, not %d.\n", $remaining, $passes, $expected));
    exit(1);
}
