<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

/**
 * What a tool may do with the connection while its request is served.
 */
interface Channel
{
    /**
     * Whether the client cancelled the request that is being served. It reads
     * what has arrived in the meantime, and never waits.
     */
    public function isCancelled(): bool;

    /**
     * Sends a notification about the request that is being served, unless the
     * client cancelled it.
     */
    public function notify(Notification $notification): void;
}
