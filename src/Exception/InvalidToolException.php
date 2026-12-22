<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A tool that cannot be registered: its name or its description is out of
 * form, or the name is taken. The server does not start with it.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5600. Its private constructor fixes the code, and each named constructor
 * states one rule.
 *
 * Preconditions: built only by its named constructors.
 *
 * Thread-safety: an exception, created for each failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new ToolRegistry($openInvoice, $openInvoice);   // MCP_5600
 *
 * References: KC-AI-007-R02; MCP 2026-07-28, tool names.
 *
 * @api
 */
final class InvalidToolException extends ConfigurationException implements McpException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: McpCode::InvalidTool, message: $message);
    }

    public static function nameOutOfForm(): self
    {
        return new self('The name of a tool has 1 to 128 ASCII letters, digits, "_", "-" or ".".');
    }

    public static function withoutDescription(string $tool): self
    {
        return new self("The tool {$tool} has no description, and a client chooses a tool by it.");
    }

    public static function nameTaken(string $tool): self
    {
        return new self("Two tools have the name {$tool}.");
    }
}
