<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A notification of the client: it is never answered.
 */
final readonly class Notification
{
    public function __construct(
        public string $method,
        public JsonObject $params,
    ) {}
}
