<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Exception\ValidationException;
use Override;

/**
 * A value that breaks a rule of the schema that was published for it. The
 * violation names the place in the words of the schema, and never repeats the
 * value or a name that the client chose, so the client may read it.
 *
 * One final class per failure (KaririCode Specification 4.11.0 §8.4): code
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
 *     assert($refused->violation->field === 'arguments.number' && $refused->violation->code === 'type');
 *     assert($refused->clientMessage() === 'Invalid arguments: arguments.number is not an integer.');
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
    private function __construct(
        /** The member, the keyword of JSON Schema that it breaks, and both in words. */
        public readonly ValidationError $violation,
    ) {
        parent::__construct(errorCode: McpCode::RefusedValue, message: 'A value does not fit its schema.');
    }

    public static function doesNotFit(ValidationError $violation): self
    {
        return new self($violation);
    }

    #[Override]
    public function clientMessage(): string
    {
        return "Invalid arguments: {$this->violation->message}.";
    }
}
