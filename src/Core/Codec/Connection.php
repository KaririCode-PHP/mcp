<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * The client, as the request that is being served sees it.
 *
 * @internal
 */
interface Connection
{
    /**
     * Whether the client cancelled the request that is being served. It reads
     * what has arrived in the meantime, and never waits.
     *
     * @phpstan-impure
     */
    public function isCancelled(): bool;

    /**
     * Tells the client how far the request that is being served is, unless
     * the client cancelled it.
     */
    public function report(Progress $progress): void;
}
