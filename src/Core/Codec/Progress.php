<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * How far the request is that asked for its progress with this token.
 *
 * @internal
 */
final readonly class Progress
{
    public function __construct(
        public int|string $token,
        public int $done,
        public int $total,
    ) {}
}
