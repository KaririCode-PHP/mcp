<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\CallOutcome;

/**
 * What an EffectHandler found under the key of an operation. Four answers, as
 * ADR-005 lists them, and only the first one has a result.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Recorded::stored($result);   // it ran now, or before with the same request
 *     Recorded::unknown();         // it was cut off, and nobody settled it yet
 *
 * References: ADR-005.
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

    /** The key belongs to another request. */
    public static function conflict(): self
    {
        return new self(CallOutcome::Conflict);
    }
}
