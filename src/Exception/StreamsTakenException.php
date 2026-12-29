<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The standard streams of the process could not be set apart for the protocol,
 * so the server does not start.
 *
 * One final class per failure (KaririCode Specification 4.11.1 §8.4): code
 * MCP_5640. Its private constructor fixes the code, and each named constructor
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
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\Exception\StreamsTakenException;
 *
 * // raised by Wire::claim() in a process whose standard streams cannot be opened
 * $failure = StreamsTakenException::forTheProtocol();
 *
 * assert($failure->errorCode === McpCode::StreamsTaken && $failure->getCode() === 5640);
 * ```
 *
 * References: MCP 2026-07-28, stdio transport.
 *
 * @experimental
 */
final class StreamsTakenException extends RuntimeException implements McpException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: McpCode::StreamsTaken, message: $message);
    }

    public static function forTheProtocol(): self
    {
        return new self('Standard input and output could not be set apart for the protocol.');
    }
}
