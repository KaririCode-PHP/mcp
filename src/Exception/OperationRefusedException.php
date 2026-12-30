<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConflictException;
use KaririCode\Mcp\ValueObject\Recorded;

/**
 * Undoes the claim of an operation that was refused after it waited. A
 * transaction is only rolled back by what its work throws, so this carries the
 * refusal out of it. OnceInTransaction catches it after the rollback and
 * returns the refusal; a rollback that fails is what the server sees instead.
 *
 * References: KC-AI-007-R04, R09; ADR-008; Specification §8.4.
 *
 * @internal
 */
final class OperationRefusedException extends ConflictException implements McpException
{
    private function __construct(public readonly Recorded $refusal)
    {
        parent::__construct(errorCode: McpCode::OperationRefused, message: 'The operation was refused after the claim of its key.');
    }

    public static function afterTheClaim(Recorded $refusal): self
    {
        return new self($refusal);
    }
}
