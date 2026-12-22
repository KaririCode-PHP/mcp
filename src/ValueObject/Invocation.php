<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Channel;

/**
 * One call, as its tool sees it: who makes it, what it may use, and the client
 * behind it.
 *
 * Preconditions: $caller comes from the context of the host.
 *
 * Thread-safety: belongs to one call.
 *
 * Side effects: isCancelled() and progress() have those of Channel.
 *
 * Example:
 *
 *     new Invocation($caller, Budget::of(milliseconds: 1_000, resultBytes: 65_536));   // in a test of a handler
 *
 * References: KC-AI-007-R04, R05, R09.
 *
 * @api
 */
final readonly class Invocation
{
    public function __construct(
        public Identity $caller,
        public Budget $budget,
        private ?Channel $channel = null,
    ) {}

    public function isCancelled(): bool
    {
        return $this->channel?->isCancelled() ?? false;
    }

    /** Reports progress to a client that asked for it, and does nothing for any other. */
    public function progress(int $done, int $total): void
    {
        $this->channel?->progress($done, $total);
    }
}
