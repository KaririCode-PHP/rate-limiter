<?php

declare(strict_types=1);

/*
 * The workload of the lane rate-limiter-middleware, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): the PSR-15 middleware sits in front of
 * every request an API serves. Devkit passes the number of passes in $argv[1]
 * and counts the instructions of one steady pass. A pass sends 1,000 PSR-7
 * requests from 1,000 client addresses through RateLimitMiddleware, with a
 * sliding window (600 a minute) in an InMemoryStore under a clock that does not
 * move, to a handler that answers 204; it reads the status and the RateLimit
 * header of every response (E-094), and a run whose count differs from the
 * expected one fails (ADR-010).
 */

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\RateLimiter\Core\Algorithm\SlidingWindow;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\Integration\Http\RateLimitHeaders;
use KaririCode\RateLimiter\Integration\Http\RateLimitMiddleware;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// middleware, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 1_000;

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

final readonly class NoContent implements RequestHandlerInterface
{
    public function __construct(private ResponseInterface $response) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->response;
    }
}

$passes = (int) ($argv[1] ?? 1);

$factory = new HttpFactory();
$limiter = new RateLimiter(
    name: 'api',
    algorithm: new SlidingWindow(),
    quotas: new FixedQuota(Quota::perMinute(600)),
    store: new InMemoryStore(new LaneClock()),
    secret: new KeySecret(str_repeat('s', 32)),
);
$middleware = new RateLimitMiddleware(
    limiter: $limiter,
    keyOf: static fn(ServerRequestInterface $request): string => (string) ($request->getServerParams()['REMOTE_ADDR'] ?? ''),
    headers: new RateLimitHeaders(policy: 'api', windowSeconds: 60),
    responses: $factory,
    streams: $factory,
);
$handler = new NoContent($factory->createResponse(204));
$requests = [];
for ($index = 0; $index < LANE_REQUESTS; ++$index) {
    $address = sprintf('10.0.%d.%d', intdiv($index, 250), $index % 250 + 1);
    $requests[] = $factory->createServerRequest('GET', 'https://api.example.com/orders', ['REMOTE_ADDR' => $address]);
}

$served = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($requests as $request) {
        $response = $middleware->process($request, $handler);
        if ($response->getStatusCode() === 204 && $response->hasHeader('RateLimit')) {
            ++$served;
        }
    }
}

if ($served !== $passes * LANE_REQUESTS) {
    fwrite(STDERR, sprintf("The lane served %d of %d requests.\n", $served, $passes * LANE_REQUESTS));
    exit(1);
}
