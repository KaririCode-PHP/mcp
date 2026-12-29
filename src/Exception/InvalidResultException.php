<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Contract\Result\ValidationError;
use KaririCode\Exception\ConfigurationException;
use Throwable;

/**
 * A result that may not leave: it breaks its schema, is too large, or holds
 * what JSON cannot carry. It is a defect of the tool, so the client reads
 * "Internal error.", and the log of the server names the rule.
 *
 * One final class per failure (KaririCode Specification 4.11.1 §8.4): code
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
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Exception\InvalidResultException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\Operation;
 * use KaririCode\OpenApi\Attribute\Property;
 *
 * $ana = new class implements Identity {
 *     public string $subject = 'ana';
 *     public array $roles = [], $scopes = [], $claims = ['tenant_id' => 'acme'];
 *     public function hasRole(string $role): bool { return false; }
 *     public function hasScope(string $scope): bool { return false; }
 *     public function hasAnyRole(string ...$roles): bool { return false; }
 *     public function hasAllScopes(string ...$scopes): bool { return false; }
 *     public function claim(string $key, mixed $default = null): mixed
 *     {
 *         return $this->claims[$key] ?? $default;
 *     }
 *     public function isAnonymous(): bool { return false; }
 * };
 * final readonly class Total
 * {
 *     public function __construct(#[Property(minimum: 0)] public int $cents) {}
 * }
 * $operation = new Operation(
 *     tool: 'invoice_total',
 *     key: 'order-2026-000042',
 *     digest: str_repeat('0', 64),
 *     invocation: new Invocation($ana, Budget::of(1_000, 4_096)),
 *     output: TypedObject::of(Total::class),
 *     allowed: static fn(): bool => true,
 * );
 *
 * try {
 *     $operation->check(new Total(-1));   // a defect of the tool: the result breaks its schema
 * } catch (InvalidResultException $refused) {
 *     assert($refused->errorCode === McpCode::InvalidResult);
 *     assert($refused->violation?->message === 'result.cents is less than 0');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @experimental
 */
final class InvalidResultException extends ConfigurationException implements McpException
{
    private function __construct(
        string $message,
        /** The member of the result, the keyword of JSON Schema that it breaks, and both in words; null when the result fits. */
        public readonly ?ValidationError $violation = null,
        /** The bytes that a result may have, when it had more. */
        public readonly ?int $bytes = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(errorCode: McpCode::InvalidResult, message: $message, previous: $previous);
    }

    public static function doesNotFit(ValidationError $violation): self
    {
        return new self('A result does not fit its schema.', $violation);
    }

    /** The cause says what cannot be sent, and where. */
    public static function notJson(Throwable $cause): self
    {
        return new self(message: 'A result holds what JSON cannot carry.', previous: $cause);
    }

    public static function tooLarge(int $bytes): self
    {
        return new self(message: 'A result has more bytes than its limit.', bytes: $bytes);
    }
}
