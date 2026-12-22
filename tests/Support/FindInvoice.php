<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\ValueObject\Invocation;
use PDO;

/**
 * @implements ToolHandler<InvoiceNumber, Invoice>
 */
final class FindInvoice implements ToolHandler
{
    public int $runs = 0;

    public function __construct(private readonly PDO $pdo) {}

    public function handle(object $input, Invocation $invocation): Invoice
    {
        ++$this->runs;
        $select = $this->pdo->prepare('SELECT customer, total FROM invoices WHERE tenant = ? AND id = ?');
        $select->execute([$invocation->caller->claim('tenant_id'), $input->id]);
        $row = $select->fetch(PDO::FETCH_ASSOC);

        return is_array($row) && is_string($row['customer']) && is_int($row['total'])
            ? new Invoice(id: $input->id, customer: $row['customer'], total: $row['total'])
            : throw new InvoiceMissing();
    }
}
