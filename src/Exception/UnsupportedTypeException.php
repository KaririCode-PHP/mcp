<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A type that its schema and its reader cannot both express. The tool is not
 * registered, so the difference never waits for a call.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5601. Its private constructor fixes the code, and each named constructor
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
 * use KaririCode\Mcp\Exception\UnsupportedTypeException;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 *
 * final readonly class Booking
 * {
 *     public function __construct(public DateTimeImmutable $at) {}
 * }
 *
 * try {
 *     TypedObject::of(Booking::class);   // no schema and reader can agree on this type
 * } catch (UnsupportedTypeException $refused) {
 *     assert($refused->errorCode === McpCode::UnsupportedType);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R03; ADR-004.
 *
 * @experimental
 */
final class UnsupportedTypeException extends ConfigurationException implements McpException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: McpCode::UnsupportedType, message: $message);
    }

    public static function because(string $where, string $rule): self
    {
        return new self("{$where} cannot be a type of a tool: {$rule}.");
    }
}
