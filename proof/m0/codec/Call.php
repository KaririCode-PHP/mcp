<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * One call of a tool, as the tool sees it.
 */
final readonly class Call
{
    public function __construct(
        public JsonObject $arguments,
        private Channel $channel,
        private int|string|null $progressToken,
    ) {}

    public function isCancelled(): bool
    {
        return $this->channel->isCancelled();
    }

    /**
     * Reports progress to a client that asked for it with a token.
     */
    public function progress(int $done, int $total): void
    {
        if ($this->progressToken === null) {
            return;
        }

        $this->channel->notify(new Notification('notifications/progress', new JsonObject([
            'progressToken' => $this->progressToken,
            'progress' => $done,
            'total' => $total,
        ])));
    }
}
