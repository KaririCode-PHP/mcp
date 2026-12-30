<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\NotFoundException;
use KaririCode\Mcp\Exception\McpCode;

final class InvoiceMissing extends NotFoundException implements ClientSafe
{
    public function __construct(private readonly string $forTheClient = 'There is no such invoice.')
    {
        parent::__construct(errorCode: McpCode::InvalidTool, message: 'No row in invoices: password=hunter2');
    }

    public function clientMessage(): string
    {
        return $this->forTheClient;
    }
}
