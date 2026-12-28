<?php

declare(strict_types=1);

namespace KaririCode\RateLimiter\Integration\Http;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\RateLimiter\Exception\ConfigurationException;
use Psr\Http\Message\ResponseInterface;

/**
 * Writes a decision into response fields, so clients can pace themselves
 * instead of discovering the limit by failing.
 *
 * Fields: RateLimit-Policy and RateLimit from
 * draft-ietf-httpapi-ratelimit-headers-12 (a draft; revisit when it becomes
 * an RFC), Retry-After on denials (RFC 9110 §10.2.3) and, opt-in, the legacy
 * X-RateLimit-Limit and X-RateLimit-Remaining. In the policy, `q` is the
 * decision's limit (bucket capacity or window limit) and `w` the window. In
 * RateLimit, `a` is the available quota and `w` the effective window, the
 * seconds within which the client can use no more than `a`: the time to a
 * full quota while allowed, which never understates the limit of a refilling
 * bucket, and the same instant as Retry-After on a denial, because the draft
 * (§5) says Retry-After should not point earlier than the end of the
 * effective window.
 *
 * Preconditions: the policy name matches [a-z0-9][a-z0-9_-]{0,63}; the window
 * is at least 1 second.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; returns new response instances (PSR-7).
 *
 * Example:
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\RateLimiter\Integration\Http\RateLimitHeaders;
 * use KaririCode\RateLimiter\ValueObject\RateLimitResult;
 *
 * $response = new HttpFactory()->createResponse(429);
 * $decision = RateLimitResult::denied(limit: 1, remaining: 0, retryAfterMs: 1000, resetAfterMs: 1000);
 * $withFields = new RateLimitHeaders(policy: 'api', windowSeconds: 60)->apply($response, $decision);
 * assert($withFields->getHeaderLine('Retry-After') === '1');
 * ```
 *
 * References: draft-ietf-httpapi-ratelimit-headers-12 §2, §3, §5; RFC 9110
 * §10.2.3; SPEC-001 §9.
 *
 * @api
 */
final readonly class RateLimitHeaders
{
    private const string POLICY = '/\A[a-z0-9][a-z0-9_-]{0,63}\z/';

    /** @throws ConfigurationException 8332 for an invalid policy name, 8336 for a window below 1 second */
    public function __construct(
        private string $policy,
        private int $windowSeconds,
        private bool $legacy = false,
    ) {
        if (preg_match(self::POLICY, $policy) !== 1) {
            throw ConfigurationException::invalidName('header policy name');
        }
        if ($windowSeconds < 1) {
            throw ConfigurationException::invalidWindow();
        }
    }

    public function apply(ResponseInterface $response, RateLimitDecision $decision): ResponseInterface
    {
        $response = $response
            ->withHeader('RateLimit-Policy', sprintf('"%s";q=%d;w=%d', $this->policy, $decision->limit, $this->windowSeconds))
            ->withHeader('RateLimit', sprintf(
                '"%s";a=%d;w=%d',
                $this->policy,
                $decision->remaining,
                $decision->allowed ? $decision->resetAfter : $decision->retryAfter,
            ));

        if (!$decision->allowed) {
            $response = $response->withHeader('Retry-After', (string) $decision->retryAfter);
        }

        return $this->legacy
            ? $response
                ->withHeader('X-RateLimit-Limit', (string) $decision->limit)
                ->withHeader('X-RateLimit-Remaining', (string) $decision->remaining)
            : $response;
    }
}
