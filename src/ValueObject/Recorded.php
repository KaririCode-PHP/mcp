<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Enum\CallOutcome;

/**
 * What an EffectHandler found under the key of an operation. Only an answered
 * claim carries a result, of the effect that ran now or of the one that ran
 * before, and $replayed tells which. A call that was refused after its claim,
 * because it is late, cancelled or no longer allowed, says nothing about the
 * key and leaves no new claim behind.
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
 * @experimental
 */
final readonly class Recorded
{
    private function __construct(
        public CallOutcome $outcome,
        public ?CheckedResult $result = null,
        public bool $replayed = false,
    ) {}

    /** The effect ran now, and this is its result. */
    public static function answered(CheckedResult $result): self
    {
        return new self(CallOutcome::Answered, $result);
    }

    /** The effect ran before under this key, and this is the result that was kept. */
    public static function replayed(CheckedResult $result): self
    {
        return new self(outcome: CallOutcome::Answered, result: $result, replayed: true);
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

    /** The client cancelled the call before its effect or stored result was used. */
    public static function cancelled(): self
    {
        return new self(CallOutcome::Cancelled);
    }

    /** The caller may not make the call now, whatever the authority said before. */
    public static function notAllowed(): self
    {
        return new self(CallOutcome::NotAllowed);
    }

    /** The key belongs to another request. */
    public static function conflict(): self
    {
        return new self(CallOutcome::Conflict);
    }
}
