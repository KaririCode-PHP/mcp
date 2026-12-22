<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

/**
 * A result that may not leave: it breaks its schema, is too large, or holds
 * what JSON cannot carry. It is a defect of the tool, so the client reads
 * "Internal error." and the rule stays in the log.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5621. Its private constructor fixes the code, and each named constructor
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
 *     $operation->check($invoice);   // MCP_5621: result.total is less than 0
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @api
 */
final class InvalidResultException extends RuntimeException implements McpException
{
    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: McpCode::InvalidResult, message: $message, previous: $previous);
    }

    public static function because(string $rule): self
    {
        return new self("A result does not fit its schema: {$rule}.");
    }

    public static function notJson(Throwable $previous): self
    {
        return new self('A result holds what JSON cannot carry.', $previous);
    }

    public static function tooLarge(int $bytes): self
    {
        return new self("A result has at most {$bytes} bytes.");
    }
}
