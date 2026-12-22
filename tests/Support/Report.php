<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

final readonly class Report
{
    public function __construct(public string $tenant, public int $invoices) {}
}
