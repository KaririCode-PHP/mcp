<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\ValueObject\Invocation;

/**
 * @implements ToolHandler<ReportOf, Report>
 */
final class WriteReport implements ToolHandler
{
    public int $runs = 0;

    public function handle(object $input, Invocation $invocation): Report
    {
        ++$this->runs;

        return new Report(tenant: $input->tenant, invoices: 0);
    }
}
