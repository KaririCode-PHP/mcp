<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\SupervisedEnd;

/**
 * How a supervised server ended.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Enum\SupervisedEnd;
 * use KaririCode\Mcp\ValueObject\SupervisedRun;
 *
 * $run = new SupervisedRun(SupervisedEnd::Finished, exitCode: 0);
 * $status = $run->end->isLimit() ? 1 : $run->exitCode ?? 1;   // the status of the supervisor
 *
 * assert($status === 0);
 * ```
 *
 * References: ADR-006.
 *
 * @internal
 */
final readonly class SupervisedRun
{
    /**
     * @param int|null $exitCode what the server returned when it finished by itself
     */
    public function __construct(
        public SupervisedEnd $end,
        public ?int $exitCode = null,
    ) {}
}
