<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Idempotency\Contract\TransactionalStore;
use KaririCode\Idempotency\ValueObject\Entry;

/**
 * A store in which something happens while a claim waits, as it does when
 * another transaction holds the key.
 */
final class WaitingStore implements TransactionalStore
{
    /** @var Closure(): void|null what happens before the claim returns */
    public ?Closure $meanwhile = null;

    public function __construct(private readonly TransactionalStore $store) {}

    public function claim(string $key, Entry $pending, int $lockSeconds): ?Entry
    {
        if ($this->meanwhile !== null) {
            ($this->meanwhile)();
        }

        return $this->store->claim($key, $pending, $lockSeconds);
    }

    public function complete(string $key, Entry $completed, int $ttlSeconds): bool
    {
        return $this->store->complete($key, $completed, $ttlSeconds);
    }

    public function release(string $key, Entry $pending): bool
    {
        return $this->store->release($key, $pending);
    }

    public function held(string $key): ?Entry
    {
        return $this->store->held($key);
    }
}
