<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;

/**
 * A number of calls for each key, and no more.
 */
final class Rate implements RateLimiter
{
    /** @var array<string, int> */
    public array $used = [];

    public function __construct(private readonly int $calls = PHP_INT_MAX) {}

    public function attempt(string $key, int $cost = 1): RateLimitDecision
    {
        $this->used[$key] = ($this->used[$key] ?? 0) + $cost;

        return $this->decision($this->used[$key] <= $this->calls);
    }

    public function peek(string $key): RateLimitDecision
    {
        return $this->decision(($this->used[$key] ?? 0) < $this->calls);
    }

    public function reset(string $key): void
    {
        unset($this->used[$key]);
    }

    private function decision(bool $allowed): RateLimitDecision
    {
        return new class ($allowed, $this->calls) implements RateLimitDecision {
            public int $remaining = 0;

            public int $retryAfter = 7;

            public int $resetAfter = 7;

            public function __construct(public bool $allowed, public int $limit) {}
        };
    }
}
