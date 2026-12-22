<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\OpenApi\Attribute\Property;

final readonly class Line
{
    public function __construct(
        #[Property(minLength: 1, maxLength: 80)]
        public string $text,
        #[Property(minimum: 1)]
        public int $quantity = 1,
    ) {}
}
