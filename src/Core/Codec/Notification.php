<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A notification of the client: it is never answered.
 *
 * @internal
 */
final readonly class Notification
{
    public function __construct(
        public string $method,
        public JsonObject $params,
    ) {}
}
