<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class Clock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-22 12:00:00');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function pass(string $interval): void
    {
        $this->now = $this->now->add(new DateInterval($interval));
    }
}
