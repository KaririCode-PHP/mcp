<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

/**
 * The transaction of an effect is still open after its call, because it could
 * not be rolled back. What it wrote can be read on that connection, and only
 * the end of the connection undoes it. So the server answers "Internal error."
 * and ends, whichever handler throws this.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5661. Its private constructor fixes the code, and each named constructor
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
 *     } catch (RollbackFailedException $failed) {
 *         throw TransactionLeftOpenException::afterAnEffect($failed);   // MCP_5661
 *     }
 *
 * References: ADR-005; ADR-006.
 *
 * @api
 */
final class TransactionLeftOpenException extends RuntimeException implements McpException
{
    private function __construct(string $message, ?Throwable $previous)
    {
        parent::__construct(errorCode: McpCode::TransactionLeftOpen, message: $message, previous: $previous);
    }

    public static function afterAnEffect(?Throwable $previous = null): self
    {
        return new self('The transaction of an effect is still open, and only the end of its connection undoes what it wrote.', $previous);
    }
}
