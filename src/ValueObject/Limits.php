<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Exception\InvalidLimitException;

/**
 * The limits that the server keeps by itself. Those of the whole process are
 * the ones of the supervisor (SupervisorLimits), and both are needed: PHP
 * cannot stop, from inside, a tool that never asks for the time.
 *
 * Preconditions: each limit is in its range.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\ValueObject\Limits;
 *
 * $limits = new Limits(callMilliseconds: 5_000, resultBytes: 262_144);
 * $budget = $limits->budget();   // one for each call
 *
 * assert($budget->resultBytes === 262_144);
 * assert($budget->milliseconds() <= 5_000 && !$budget->isOver());
 * ```
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @experimental
 */
final readonly class Limits
{
    private const int DAY = 86_400_000;

    private const int GIBIBYTE = 1_073_741_824;

    /**
     * @param int $callMilliseconds  the time in which a call can still start something
     * @param int $messageBytes      the bytes of one line of the client; a longer one is dropped while it arrives
     * @param int $messageNames      the names in one message, because many of them that collide cost far more time than their bytes
     * @param int $resultBytes       the bytes of one result, before the answer repeats it as text, or of the text of a refusal
     * @param int $writeMilliseconds how long an answer waits for a client that reads nothing, before the server gives up on it
     *
     * @throws InvalidLimitException
     */
    public function __construct(
        public int $callMilliseconds = 30_000,
        public int $messageBytes = 1_048_576,
        public int $messageNames = 10_000,
        public int $resultBytes = 1_048_576,
        public int $writeMilliseconds = 10_000,
    ) {
        self::within(limit: 'callMilliseconds', value: $callMilliseconds, most: self::DAY);
        self::within(limit: 'messageBytes', value: $messageBytes, most: self::GIBIBYTE);
        self::within(limit: 'messageNames', value: $messageNames, most: self::GIBIBYTE);
        self::within(limit: 'resultBytes', value: $resultBytes, most: self::GIBIBYTE);
        self::within(limit: 'writeMilliseconds', value: $writeMilliseconds, most: self::DAY);
    }

    public function budget(): Budget
    {
        return Budget::of(milliseconds: $this->callMilliseconds, resultBytes: $this->resultBytes);
    }

    private static function within(string $limit, int $value, int $most): void
    {
        if ($value < 1 || $value > $most) {
            throw InvalidLimitException::outOfRange(limit: $limit, least: 1, most: $most);
        }
    }
}
