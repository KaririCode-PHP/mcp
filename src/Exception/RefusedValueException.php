<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\ValidationException;
use Override;

/**
 * A value that breaks a rule of the schema that was published for it. The rule
 * names the place in the words of the schema, and never repeats the value or a
 * name that the client chose.
 *
 * One final class per failure (KaririCode Specification 4.9.0 §8.4): code
 * MCP_5620. Its private constructor fixes the code, and each named constructor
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
 * use KaririCode\Mcp\Exception\RefusedValueException;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\OpenApi\Attribute\Property;
 * use KaririCode\Serializer\ValueObject\JsonObject;
 *
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(#[Property(minimum: 1)] public int $number) {}
 * }
 *
 * try {
 *     TypedObject::of(InvoiceNumber::class)->read(new JsonObject(['number' => '42']));
 * } catch (RefusedValueException $refused) {
 *     assert($refused->rule === 'arguments.number is not an integer');
 *     assert($refused->clientMessage() === "Invalid arguments: {$refused->rule}.");
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R03; ADR-004.
 *
 * @experimental
 */
final class RefusedValueException extends ValidationException implements McpException, ClientSafe
{
    private function __construct(public readonly string $rule)
    {
        parent::__construct(errorCode: McpCode::RefusedValue, message: "A value does not fit its schema: {$rule}.");
    }

    public static function because(string $rule): self
    {
        return new self($rule);
    }

    #[Override]
    public function clientMessage(): string
    {
        return "Invalid arguments: {$this->rule}.";
    }
}
