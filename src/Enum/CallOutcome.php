<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Enum;

/**
 * How a call can end. The log has no other label, and the client reads the
 * text beside it.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Enum\CallOutcome;
 *
 * $outcome = CallOutcome::Unknown;
 *
 * assert($outcome->value === 'unknown');          // the label in the log
 * assert($outcome->state() === 'unknown');        // sent to the client in _meta
 * assert(str_contains($outcome->text(), 'Do not send it under another key'));
 * assert(CallOutcome::NotAllowed->state() === null);
 * ```
 *
 * References: KC-AI-007-R12; ADR-005.
 *
 * @experimental
 */
enum CallOutcome: string
{
    case Answered = 'answered';
    case UnknownTool = 'unknown_tool';
    case InvalidArguments = 'invalid_arguments';
    case NotAllowed = 'not_allowed';
    case TooManyCalls = 'too_many_calls';
    case Late = 'late';
    case Cancelled = 'cancelled';
    case RefusedByTool = 'refused_by_tool';
    case AlreadyRan = 'already_ran';
    case Unknown = 'unknown';
    case Conflict = 'conflict';
    case Failed = 'failed';

    public function text(): string
    {
        return match ($this) {
            self::Answered => 'The tool answered.',
            self::UnknownTool => 'There is no such tool.',
            self::InvalidArguments => 'The arguments do not fit the tool.',
            self::NotAllowed => 'The caller may not make this call.',
            self::TooManyCalls => 'There were too many calls. Wait before the next one.',
            self::Late => 'There was no time left to start the call.',
            self::Cancelled => 'The client cancelled the call before it started.',
            self::RefusedByTool => 'The tool refused the call.',
            self::AlreadyRan => 'This operation already ran, and its result is no longer kept. It did not run again.',
            self::Unknown => 'It is not known whether this operation ran. It did not run now, and it will not until the application settles it. Do not send it under another key.',
            self::Conflict => 'The idempotency key belongs to another request. Nothing ran.',
            self::Failed => 'The call failed.',
        };
    }

    /** What the idempotency extension calls this outcome, or null when it says nothing about the key. */
    public function state(): ?string
    {
        return match ($this) {
            self::AlreadyRan, self::Unknown, self::Conflict => $this->value,
            default => null,
        };
    }
}
