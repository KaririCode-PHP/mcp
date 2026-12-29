<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * The supervisor cannot do its work here, so it does not start the server.
 *
 * One final class per failure (KaririCode Specification 4.11.1 §8.4): code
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
 * ```php
 * use KaririCode\Mcp\Core\Supervision\Supervisor;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\Exception\SupervisionException;
 * use KaririCode\Mcp\ValueObject\SupervisorLimits;
 *
 * $limits = new SupervisorLimits(5_000, 268_435_456, 1_048_576, processes: 0);
 * [$input, $output, $errors] = [tmpfile(), tmpfile(), tmpfile()];
 *
 * try {
 *     (new Supervisor($limits))->run(['/opt/invoices/missing-server'], $input, $output, $errors);
 * } catch (SupervisionException $refused) {
 *     assert($refused->errorCode === McpCode::Supervision);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @internal
 */
final class SupervisionException extends ConfigurationException implements McpException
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
        return new self('The server lost its supervisor, or the two are not of the same version of this package.');
    }

    public static function serverNotStarted(): self
    {
        return new self('The command of the server could not be started.');
    }
}
