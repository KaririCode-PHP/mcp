<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\OpenApi\Attribute\Property;

final readonly class NewInvoice
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        #[Property(description: 'Who pays.', minLength: 1, maxLength: 80)]
        public string $customer,
        #[Property(description: 'In cents.', minimum: 1)]
        public int $total,
        #[Property(items: Line::class)]
        public array $lines = [],
    ) {}
}
