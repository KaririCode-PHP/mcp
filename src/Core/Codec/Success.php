<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The answer to a request that was served.
 *
 * @internal
 */
final readonly class Success
{
    public function __construct(
        public int|string $id,
        public JsonObject $result,
    ) {}
}
