<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\CallOutcome;

/**
 * What an EffectHandler found under the key of an operation. Only an answered
 * claim carries a result; a late invocation returns no information about the
 * key and does not leave a newly acquired claim behind.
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
 * use KaririCode\Mcp\Enum\CallOutcome;
 * use KaririCode\Mcp\ValueObject\Recorded;
 *
 * $recorded = Recorded::unknown();   // it was cut off, and nobody settled it yet
 *
 * assert($recorded->outcome === CallOutcome::Unknown && $recorded->result === null);
 * assert(Recorded::conflict()->outcome === CallOutcome::Conflict);
 * ```
 *
 * References: ADR-005, ADR-006.
 *
 * @api
 */
final readonly class Recorded
{
    private function __construct(
        public CallOutcome $outcome,
        public ?CheckedResult $result = null,
    ) {}

    /** The result that is under the key: of the effect that ran now, or of the one that ran before. */
    public static function stored(CheckedResult $result): self
    {
        return new self(CallOutcome::Answered, $result);
    }

    /** The effect ran before, and its result is no longer kept. */
    public static function alreadyRan(): self
    {
        return new self(CallOutcome::AlreadyRan);
    }

    /** The key was claimed and has no result. Nothing runs under it until the application finds out what happened. */
    public static function unknown(): self
    {
        return new self(CallOutcome::Unknown);
    }

    /** The invocation expired before its effect or stored result was used. */
    public static function late(): self
    {
        return new self(CallOutcome::Late);
    }

    /** The key belongs to another request. */
    public static function conflict(): self
    {
        return new self(CallOutcome::Conflict);
    }
}
