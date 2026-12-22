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
 * @internal
 */
final readonly class Call implements Channel
{
    /**
     * @param string|null $key   the idempotency key of a call to a tool that changes something
     * @param string|null $trace the trace that the client says the call belongs to
     */
    public function __construct(
        public JsonObject $arguments,
        private Connection $connection,
        private int|string|null $progressToken = null,
        public ?string $key = null,
        public ?string $trace = null,
    ) {}

    #[Override]
    public function isCancelled(): bool
    {
        return $this->connection->isCancelled();
    }

    /**
     * Reports progress to a client that asked for it with a token.
     */
    #[Override]
    public function progress(int $done, int $total): void
    {
        if ($this->progressToken !== null) {
            $this->connection->report(new Progress(token: $this->progressToken, done: $done, total: $total));
        }
    }
}
