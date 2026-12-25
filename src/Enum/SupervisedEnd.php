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
 *     $run->end === SupervisedEnd::Memory;   // the supervisor ended it
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @api
 */
enum SupervisedEnd: string
{
    case Finished = 'finished';
    case ClientGone = 'client gone';
    case Stopped = 'stopped';
    case Control = 'control';
    case Time = 'time';
    case Memory = 'memory';
    case Writing = 'writing';
    case Processes = 'child processes';

    /** Whether the server passed a limit. */
    public function isLimit(): bool
    {
        return match ($this) {
            self::Time, self::Memory, self::Writing, self::Processes => true,
            default => false,
        };
    }
}
