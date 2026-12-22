<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Exception\InvalidToolException;

/**
 * The name of a tool and what it is for. A model chooses a tool by them, so
 * the description says what the tool does and when to use it.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new ToolInfo(name: 'find_invoice', description: 'Finds one invoice by its number.');
 *
 * References: MCP 2026-07-28, tool names; KC-AI-007-R02.
 *
 * @api
 */
final readonly class ToolInfo
{
    private const string NAME = '/\A[A-Za-z0-9_.-]{1,128}\z/';

    /**
     * @throws InvalidToolException
     */
    public function __construct(
        public string $name,
        public string $description,
    ) {
        if (preg_match(self::NAME, $name) !== 1) {
            throw InvalidToolException::nameOutOfForm();
        }

        if (trim($description) === '') {
            throw InvalidToolException::withoutDescription($name);
        }
    }
}
