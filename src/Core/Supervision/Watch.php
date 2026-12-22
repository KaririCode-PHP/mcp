<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\ValueObject\SupervisorLimits;

/**
 * Compares a server with its limits. The time and the bytes are of the message
 * that is served, which the server tells with its pulse. Before its first pulse
 * it is starting, and that has the same time.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to one supervisor.
 *
 * Side effects: reads the monotonic clock and /proc.
 *
 * Example:
 *
 *     $watch->pulse('0');            // the server waits for a message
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

    /**
     * Takes what the server said since the last time.
     *
     * @return bool whether another message began, so that its bytes are counted from here
     *
     * @phpstan-impure
     */
    public function pulse(string $states): bool
    {
        $began = str_contains($states, '1');

        if ($states !== '') {
            $this->since = str_ends_with($states, '1') ? self::now() : null;
            $this->next = min($this->next, self::now() + self::BUSY);
        }

        return $began;
    }

    /**
     * The first limit that the server passed, or null.
     *
     * @phpstan-impure
     */
    public function passed(int $written): ?SupervisedEnd
    {
        return match (true) {
            $this->since !== null && self::now() - $this->since > $this->limits->callMilliseconds * 1_000_000 => SupervisedEnd::Time,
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
        return $this->since === null ? max(0, intdiv($this->next - self::now(), 1_000)) : 10_000;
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
        $members = $this->tree->members();

        return match (true) {
            count($members) - 1 > $this->limits->processes => SupervisedEnd::Processes,
            array_sum($members) > $this->limits->memoryBytes => SupervisedEnd::Memory,
            default => null,
        };
    }
}
