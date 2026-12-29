<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A limit out of its range. A limit of zero, or one so high that it limits
 * nothing, is a mistake of the configuration.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5602. Its private constructor fixes the code, and each named constructor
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
 * use KaririCode\Mcp\Exception\InvalidLimitException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\ValueObject\Limits;
 *
 * try {
 *     new Limits(callMilliseconds: 0);
 * } catch (InvalidLimitException $refused) {
 *     assert($refused->errorCode === McpCode::InvalidLimit);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R09.
 *
 * @experimental
 */
final class InvalidLimitException extends ConfigurationException implements McpException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: McpCode::InvalidLimit, message: $message);
    }

    public static function outOfRange(string $limit, int $least, int $most): self
    {
        return new self("{$limit} goes from {$least} to {$most}.");
    }
}
