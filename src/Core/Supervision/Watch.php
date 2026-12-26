<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\ValueObject\SupervisorLimits;

/**
 * Compares a server with its limits. The time and the bytes are of the message
 * that is served, including the acknowledged output drain. Startup has
 * the same deadline; quiet idle has only resource and output limits.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to one supervisor.
 *
 * Side effects: reads the monotonic clock and /proc.
 *
 * Example:
 *
 *     $watch->idle();            // the server waits for a message
 *     $watch->passed(written: 0);    // null
 *
 * References: ADR-006.
 *
 * @internal
 */
final class Watch
{
    /** How often /proc is read while a message is served: every 50 ms. */
    private const int BUSY = 50_000_000;

    /** And while none is: every second. */
    private const int IDLE = 1_000_000_000;

    /** When the message that is served began, or null when none is. */
    private ?int $since;

    private int $next = 0;

    public function __construct(
        private readonly SupervisorLimits $limits,
        private readonly ProcessTree $tree,
    ) {
        $this->since = self::now();
    }

    /** Starts a bounded transition from idle, or retains the existing deadline. */
    public function begin(): void
    {
        $this->since ??= self::now();
        $this->next = min($this->next, self::now() + self::BUSY);
    }

    public function idle(): void
    {
        $this->since = null;
    }

    /** @param array<int,int> $members */
    public function inspect(array $members): ?SupervisedEnd
    {
        $this->next = self::now() + ($this->since === null ? self::IDLE : self::BUSY);

        return $this->resources($members);
    }

    /**
     * The first limit that the server passed, or null.
     *
     * @phpstan-impure
     */
    public function passed(int $written): ?SupervisedEnd
    {
        return match (true) {
            $this->since !== null && self::now() - $this->since >= $this->limits->callMilliseconds * 1_000_000 => SupervisedEnd::Time,
            $written > $this->limits->writtenBytes => SupervisedEnd::Writing,
            default => $this->crowded(),
        };
    }

    /**
     * The microseconds until something has to be looked at again.
     *
     * @phpstan-impure
     */
    public function pause(): int
    {
        return $this->since === null
            ? max(0, intdiv($this->next - self::now(), 1_000))
            : max(0, min(10_000, intdiv($this->since + $this->limits->callMilliseconds * 1_000_000 - self::now(), 1_000)));
    }

    private static function now(): int
    {
        return (int) hrtime(true);
    }

    private function crowded(): ?SupervisedEnd
    {
        $now = self::now();

        if ($now < $this->next) {
            return null;
        }

        $this->next = $now + ($this->since === null ? self::IDLE : self::BUSY);
        return $this->resources($this->tree->members());
    }

    /** @param array<int,int> $members */
    private function resources(array $members): ?SupervisedEnd
    {
        return match (true) {
            count($members) - 1 > $this->limits->processes => SupervisedEnd::Processes,
            array_sum($members) > $this->limits->memoryBytes => SupervisedEnd::Memory,
            default => null,
        };
    }
}
