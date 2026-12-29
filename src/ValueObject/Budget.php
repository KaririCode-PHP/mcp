<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

/**
 * What one call may use: the time until its deadline, and the bytes of its
 * result. The deadline is cooperative. The package starts nothing after it,
 * and a tool that takes long asks for it; the supervisor outside the process
 * ends the ones that do not.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; it reads the monotonic clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\ValueObject\Budget;
 *
 * $budget = Budget::of(milliseconds: 60_000, resultBytes: 65_536);
 * assert(!$budget->isOver() && $budget->milliseconds() <= 60_000);
 *
 * $spent = Budget::of(milliseconds: 0, resultBytes: 65_536);
 * assert($spent->isOver() && $spent->milliseconds() === 0);   // start nothing more
 * ```
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @experimental
 */
final readonly class Budget
{
    private function __construct(
        private int $deadline,
        public int $resultBytes,
    ) {}

    public static function of(int $milliseconds, int $resultBytes): self
    {
        return new self(deadline: hrtime(true) + $milliseconds * 1_000_000, resultBytes: $resultBytes);
    }

    /** @phpstan-impure Reads the monotonic clock, not an immutable value. */
    public function isOver(): bool
    {
        return hrtime(true) >= $this->deadline;
    }

    /** The milliseconds that are left, for the timeout of what the tool waits for; 0 when it is over.
     * @phpstan-impure
     */
    public function milliseconds(): int
    {
        return max(0, intdiv($this->deadline - hrtime(true), 1_000_000));
    }
}
