<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

/**
 * What a tool may do with the client while its call runs.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to the one call that runs.
 *
 * Side effects: isCancelled() reads what has arrived, and never waits;
 * progress() writes to the client that asked for it.
 *
 * Example:
 *
 *     while (!$channel->isCancelled() && $this->copyOneMore()) { $channel->progress($copied, $all); }
 *
 * References: MCP 2026-07-28, cancellation and progress.
 *
 * @api
 */
interface Channel
{
    /** @phpstan-impure */
    public function isCancelled(): bool;

    public function progress(int $done, int $total): void;
}
