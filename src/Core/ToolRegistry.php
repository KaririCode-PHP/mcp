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
 *     $tools = new ToolRegistry($findInvoice, $openInvoice);
 *     $tools->find('find_invoice');   // the tool
 *     $tools->find('FindInvoice');    // null
 *
 * References: KC-AI-007-R02.
 *
 * @api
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
