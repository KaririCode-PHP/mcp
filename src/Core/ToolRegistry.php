<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Exception\InvalidToolException;

/**
 * The tools that the application registered, in that order. A name selects one
 * of them or nothing: it never becomes a class, a method or a path.
 *
 * Preconditions: no two tools have one name.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\Core\ReadingTool;
 * use KaririCode\Mcp\Core\ToolRegistry;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 * use KaririCode\OpenApi\Attribute\Property;
 *
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(#[Property(minimum: 1)] public int $number) {}
 * }
 * $handler = new class implements ToolHandler {
 *     public function handle(object $input, Invocation $invocation): object { return $input; }
 * };
 * $type = TypedObject::of(InvoiceNumber::class);
 * $find = new ReadingTool(new ToolInfo('find_invoice', 'Finds an invoice.'), $type, $type, $handler);
 * $tools = new ToolRegistry($find);
 *
 * assert($tools->find('find_invoice') === $find && $tools->all() === [$find]);
 * assert($tools->find('FindInvoice') === null);   // a name never becomes a class or a method
 * ```
 *
 * References: KC-AI-007-R02.
 *
 * @experimental
 */
final readonly class ToolRegistry
{
    /** @var array<string, Tool> */
    private array $tools;

    /**
     * @throws InvalidToolException
     */
    public function __construct(Tool ...$tools)
    {
        $named = [];

        foreach ($tools as $tool) {
            $named[$tool->name] = array_key_exists($tool->name, $named) ? throw InvalidToolException::nameTaken($tool->name) : $tool;
        }

        $this->tools = $named;
    }

    public function find(string $name): ?Tool
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return list<Tool>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }
}
