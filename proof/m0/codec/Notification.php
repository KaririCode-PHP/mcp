<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A message that is never answered, from either side.
 */
final readonly class Notification
{
    public function __construct(
        public string $method,
        public JsonObject $params,
    ) {}
}
