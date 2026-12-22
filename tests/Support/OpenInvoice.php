<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\ValueObject\Invocation;
use PDO;

/**
 * Writes one invoice, and counts how often it ran.
 *
 * @implements ToolHandler<NewInvoice, Invoice>
 */
final class OpenInvoice implements ToolHandler
{
    public int $runs = 0;

    /**
     * @param Closure(Invoice): Invoice|null $after what happens between the write and the return
     */
    public function __construct(private readonly PDO $pdo, public ?Closure $after = null) {}

    public function handle(object $input, Invocation $invocation): Invoice
    {
        ++$this->runs;
        $insert = $this->pdo->prepare('INSERT INTO invoices (tenant, customer, total) VALUES (?, ?, ?)');
        $insert->execute([$invocation->caller->claim('tenant_id'), $input->customer, $input->total]);
        $invoice = new Invoice(id: (int) $this->pdo->lastInsertId(), customer: $input->customer, total: $input->total);

        return $this->after === null ? $invoice : ($this->after)($invoice);
    }
}
