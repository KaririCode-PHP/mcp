<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\DeadlineExceededException;

/**
 * Rolls back a claim when the invocation expired before dispatch or replay.
 * The transactional adapter converts this controlled abort into a late result
 * only after the transaction has been undone.
 *
 * References: KC-AI-007-R09; ADR-006; Specification §8.4.
 * @internal
 */
final class DispatchDeadlineException extends DeadlineExceededException implements McpException
{
    private function __construct()
    {
        parent::__construct(errorCode: McpCode::DispatchDeadline, message: 'The operation reached its invocation deadline before dispatch or replay.');
    }

    public static function beforeDispatch(): self
    {
        return new self();
    }
}
