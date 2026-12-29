<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;
use Throwable;

/**
 * A tool that cannot be registered: its name or its description is out of
 * form, or the name is taken. The server does not start with it.
 *
 * One final class per failure (KaririCode Specification 4.11.1 §8.4): code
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
 * ```php
 * use KaririCode\Mcp\Exception\InvalidToolException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 *
 * try {
 *     new ToolInfo('open invoice', 'Opens an invoice.');   // a name holds no space
 * } catch (InvalidToolException $refused) {
 *     assert($refused->errorCode === McpCode::InvalidTool);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R02; MCP 2026-07-28, tool names.
 *
 * @experimental
 */
final class InvalidToolException extends ConfigurationException implements McpException
{
    private function __construct(
        string $message,
        /** The name of the tool; null when the name itself is out of form. */
        public readonly ?string $tool = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(errorCode: McpCode::InvalidTool, message: $message, previous: $previous);
    }

    public static function nameOutOfForm(): self
    {
        return new self('The name of a tool has 1 to 128 ASCII letters, digits, "_", "-" or ".".');
    }

    public static function withoutDescription(string $tool): self
    {
        return new self('A tool has a description, because a client chooses a tool by it.', $tool);
    }

    public static function nameTaken(string $tool): self
    {
        return new self('Each tool of a server has a name of its own.', $tool);
    }

    /** The cause says what cannot be sent, and where. */
    public static function notJson(string $tool, Throwable $cause): self
    {
        return new self(message: 'The definition of a tool holds what JSON cannot carry.', tool: $tool, previous: $cause);
    }
}
