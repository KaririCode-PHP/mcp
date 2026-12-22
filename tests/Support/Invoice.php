<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\OpenApi\Attribute\Property;

final readonly class Invoice
{
    public function __construct(
        public int $id,
        public string $customer,
        #[Property(minimum: 1)]
        public int $total,
    ) {}
}
