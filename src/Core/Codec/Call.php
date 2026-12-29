<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Mcp\Contract\Channel;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;

/**
 * One call of a tool, as the protocol read it. Its arguments are what the
 * client sent, and no tool sees them before they fit its input type.
 *
 * It lasts as long as the tool runs. A tool that keeps it longer has no client
 * any more: the token of its progress is only good for an active request, and
 * the request that the connection serves then is another one.
 *
 * @internal
 */
final class Call implements Channel
{
    private bool $ended = false;

    /** The last progress that was reported. */
    private ?int $reached = null;

    /**
     * @param RequestMeta $meta its key, its trace and the token of its progress
     */
    public function __construct(
        public readonly JsonObject $arguments,
        public readonly RequestMeta $meta,
        private readonly Connection $connection,
    ) {}

    public function end(): void
    {
        $this->ended = true;
    }

    #[Override]
    public function isCancelled(): bool
    {
        return $this->ended || $this->connection->isCancelled();
    }

    /**
     * Reports progress to a client that asked for it with a token.
     */
    #[Override]
    public function progress(int $done, int $total): void
    {
        $token = $this->meta->progressToken;

        if ($this->ended || $token === null || ($this->reached !== null && $done <= $this->reached)) {
            return;
        }

        $this->reached = $done;
        $this->connection->report(new Progress(token: $token, done: $done, total: $total));
    }
}
