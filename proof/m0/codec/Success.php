<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The answer to a request that was served.
 */
final readonly class Success
{
    public function __construct(
        public int|string $id,
        public JsonObject $result,
    ) {}
}
