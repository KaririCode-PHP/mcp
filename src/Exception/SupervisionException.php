<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The supervisor cannot do its work here, so it does not start the server.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5680. Its private constructor fixes the code, and each named constructor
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
 *     new Supervisor($limits);   // MCP_5680 on a system without /proc
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @api
 */
final class SupervisionException extends RuntimeException implements McpException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: McpCode::Supervision, message: $message);
    }

    public static function systemNotSupported(): self
    {
        return new self('The supervisor needs Linux with /proc, and the PHP extension posix: without them it could not end what the server started.');
    }

    public static function signalsNotSupported(): self
    {
        return new self('The supervisor needs the PHP extension pcntl: without it, whoever ends the supervisor leaves the server running.');
    }

    public static function invalidControl(): self
    {
        return new self('The private supervision channel failed its acknowledged epoch protocol.');
    }

    public static function serverNotStarted(): self
    {
        return new self('The command of the server could not be started.');
    }
}
