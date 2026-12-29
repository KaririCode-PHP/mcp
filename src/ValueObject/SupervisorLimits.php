<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Exception\InvalidLimitException;

/**
 * What a server may use before its supervisor ends it. They belong to the
 * deployment, so none has a default.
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
 * use KaririCode\Mcp\ValueObject\SupervisorLimits;
 *
 * $limits = new SupervisorLimits(callMilliseconds: 30_000, memoryBytes: 268_435_456,
 *     writtenBytes: 8_388_608, processes: 0);
 *
 * assert($limits->processes === 0);   // the server may start no child process
 * assert($limits->memoryBytes === 256 * 1024 * 1024);
 * ```
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @internal
 */
final readonly class SupervisorLimits
{
    private const int DAY = 86_400_000;

    /**
     * @param int $callMilliseconds the time of one message, from its reading to its last byte; the start of the server has the same time
     * @param int $memoryBytes      the resident memory of the server and of every process that it started, together
     * @param int $writtenBytes     what they write to standard output and standard error while one message is served
     * @param int $processes        the child processes that may live at once, 0 for a server that starts none
     *
     * @throws InvalidLimitException
     */
    public function __construct(
        public int $callMilliseconds,
        public int $memoryBytes,
        public int $writtenBytes,
        public int $processes,
    ) {
        self::within(limit: 'callMilliseconds', value: $callMilliseconds, least: 1, most: self::DAY);
        self::within(limit: 'memoryBytes', value: $memoryBytes, least: 1, most: PHP_INT_MAX);
        self::within(limit: 'writtenBytes', value: $writtenBytes, least: 1, most: PHP_INT_MAX);
        self::within(limit: 'processes', value: $processes, least: 0, most: 32_768);
    }

    private static function within(string $limit, int $value, int $least, int $most): void
    {
        if ($value < $least || $value > $most) {
            throw InvalidLimitException::outOfRange(limit: $limit, least: $least, most: $most);
        }
    }
}
