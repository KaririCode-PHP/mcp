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
 *     $run->end->isLimit() ? 1 : $run->exitCode;
 *
 * References: ADR-006.
 *
 * @api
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
