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
 * $finished = new SupervisedRun(SupervisedEnd::Finished, exitCode: 0);
 * $ended = new SupervisedRun(SupervisedEnd::Memory);
 *
 * assert(($finished->exitCode ?? 1) === 0);   // the status of the supervisor
 * assert(($ended->exitCode ?? 1) === 1);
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
