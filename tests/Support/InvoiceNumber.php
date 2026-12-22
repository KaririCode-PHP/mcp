<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\OpenApi\Attribute\Property;

final readonly class InvoiceNumber
{
    public function __construct(#[Property(minimum: 1)] public int $id) {}
}
