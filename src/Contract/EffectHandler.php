<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;

/**
 * One effect under one key. It claims the key of the operation, runs the
 * effect and stores the result in one transaction, and says what it found
 * under the key. Only a key that was never used runs anything, however much
 * time passed.
 *
 * OnceInTransaction does this around a ToolHandler, with kariricode/idempotency.
 * A use case that already keeps its key can implement the port itself.
 *
 * Preconditions: $input is of the type that the tool was registered with; the
 * authority said yes to this very call, a repeated one included. The claim of a
 * key can wait, and that yes is then old. So ask $operation->refusal() when the
 * claim returned, before the effect starts or a stored result is read. When it
 * is not null, undo a new claim and return it, but only after the rollback. Read
 * nothing in the transaction before the claim: MySQL and MariaDB go on showing
 * what was committed at the first read, so the rights from before the wait too.
 *
 * Thread-safety: two processes may handle the same key at once, and one of them
 * runs the effect.
 *
 * Side effects: the effect, its key and its result, or none of them. Of what it
 * could not undo, the check of the server says that the process is not healthy.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\EffectHandler;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\Operation;
 * use KaririCode\Mcp\ValueObject\Recorded;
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
 * final class OnePerKey implements EffectHandler
 * {
 *     private array $results = [];
 *     public function handle(object $input, Operation $operation): Recorded
 *     {
 *         // in production the key, the effect and the result share one transaction,
 *         // and a refusal after the claim undoes it
 *         $refusal = $operation->refusal();
 *         if ($refusal !== null) {
 *             return $refusal;
 *         }
 *         if (isset($this->results[$operation->key])) {
 *             return Recorded::replayed($this->results[$operation->key]);
 *         }
 *         return Recorded::answered($this->results[$operation->key] = $operation->check($input));
 *     }
 * }
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(#[Property(minimum: 1)] public int $number) {}
 * }
 * $operation = new Operation(
 *     tool: 'open_invoice',
 *     key: 'order-2026-000042',
 *     digest: hash('sha256', '{"number":42}'),
 *     invocation: new Invocation($ana, Budget::of(1_000, 4_096)),
 *     output: TypedObject::of(InvoiceNumber::class),
 *     allowed: static fn(): bool => true,
 * );
 *
 * $recorded = (new OnePerKey())->handle(new InvoiceNumber(42), $operation);
 * assert($recorded->result?->json === '{"number":42}');
 * ```
 *
 * References: KC-AI-007-R04, R08, R09; ADR-005, ADR-006, ADR-008;
 * ASVS 5.0 V2.3.3, V2.3.4, V8.3.1.
 *
 * @template I of object
 *
 * @experimental
 */
interface EffectHandler
{
    /**
     * @param I $input
     */
    public function handle(object $input, Operation $operation): Recorded;
}
