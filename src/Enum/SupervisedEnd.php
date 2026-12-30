<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Enum;

/**
 * Why a supervised server is over.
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
 * use KaririCode\Mcp\Enum\SupervisedEnd;
 *
 * assert(SupervisedEnd::Memory->reason() === 'the server passed its limit of memory, so it was ended with all that it started');
 * assert(SupervisedEnd::Finished->reason() === null);   // it ended by itself, when it was done
 * ```
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @internal
 */
enum SupervisedEnd: string
{
    /** By itself, with no message in work: after its input ended, or when the host said that the process is not healthy. */
    case Finished = 'finished';

    /** Before it was ready, while it served a message, or by a signal: an error at its start, a tool that ended the process, or a crash of PHP. */
    case Crashed = 'crashed';

    /** A process that a tool left holds the output, so nobody can tell to which call its bytes belong. */
    case Leftover = 'leftover';

    /** It broke the protocol of its supervision, as a server of another version of this package does. */
    case Control = 'control';

    case ClientGone = 'client gone';
    case Stopped = 'stopped';
    case Time = 'time';
    case Memory = 'memory';
    case Writing = 'writing';
    case Processes = 'child processes';

    /** What the supervisor says of it, for whoever reads the log of the host; null when there is nothing to say. */
    public function reason(): ?string
    {
        return match ($this) {
            self::Finished => null,
            self::Crashed => 'the server ended before it was ready, while it served a message, or by a signal',
            self::Leftover => 'a process that a tool left can still write to the client, so the server was ended with all that it started',
            self::Control => 'the server does not follow the protocol of this supervisor, so it was ended with all that it started',
            self::ClientGone => 'the client is gone, so the server was ended with all that it started',
            self::Stopped => 'told to stop, so the server was ended with all that it started',
            self::Time, self::Memory, self::Writing, self::Processes => "the server passed its limit of {$this->value}, so it was ended with all that it started",
        };
    }
}
