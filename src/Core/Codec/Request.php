<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A request of the client: it waits for one answer, under its id.
 *
 * @internal
 */
final readonly class Request
{
    public function __construct(
        public int|string $id,
        public string $method,
        public JsonObject $params,
    ) {}
}
