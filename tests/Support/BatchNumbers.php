<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\OpenApi\Attribute\Property;
use KaririCode\OpenApi\Enum\ScalarType;

final readonly class BatchNumbers
{
    /** @param list<int> $numbers */
    public function __construct(#[Property(items: ScalarType::Integer)] public array $numbers) {}
}
