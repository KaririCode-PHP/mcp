<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Exception\InvalidLimitException;

/**
 * What one call may use: the time until its deadline, and the bytes of its
 * result. The deadline is cooperative. The package starts nothing after it,
 * and a tool that takes long asks for it; the supervisor outside the process
 * ends the ones that do not.
 *
 * Preconditions: each number is in its range.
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
    private const int DAY = 86_400_000;

    private const int GIBIBYTE = 1_073_741_824;

    private function __construct(
        private int $deadline,
        public int $resultBytes,
    ) {}

    /**
     * @param int $milliseconds from now on; 0 for a budget that is spent
     *
     * @throws InvalidLimitException
     */
    public static function of(int $milliseconds, int $resultBytes): self
    {
        if ($milliseconds < 0 || $milliseconds > self::DAY) {
            throw InvalidLimitException::outOfRange(limit: 'milliseconds', least: 0, most: self::DAY);
        }

        if ($resultBytes < 1 || $resultBytes > self::GIBIBYTE) {
            throw InvalidLimitException::outOfRange(limit: 'resultBytes', least: 1, most: self::GIBIBYTE);
        }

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
