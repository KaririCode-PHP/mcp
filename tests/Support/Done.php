<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

final readonly class Done
{
    public function __construct(public bool $done = true) {}
}
