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
 * ```php
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 *
 * $info = new ToolInfo('find_invoice', 'Finds one invoice by its number. Use it before a refund.');
 *
 * assert($info->name === 'find_invoice');
 * assert(str_contains($info->description, 'refund'));   // what a model chooses the tool by
 * ```
 *
 * References: MCP 2026-07-28, tool names; KC-AI-007-R02.
 *
 * @experimental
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
