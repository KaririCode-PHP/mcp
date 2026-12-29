<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\Invocation;

/**
 * What a tool does, as a named class. By itself it is a tool that reads; one
 * that changes something is an EffectHandler, which has a key.
 *
 * It runs only after the arguments fit the input type and the authority said
 * yes to them. A failure that is ClientSafe reaches the client as its
 * clientMessage(), when its family is one that a client can act on, such as
 * NotFound or Conflict. One of Configuration, ContainerFailure or Runtime
 * itself, or of no family, is a fault of the server. That one, and any failure
 * that is not ClientSafe, reaches the client as "Internal error."
 *
 * Preconditions: $input is of the type that the tool was registered with.
 *
 * Thread-safety: one call runs at a time.
 *
 * Side effects: those of the tool.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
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
 * final readonly class FindInvoice implements ToolHandler
 * {
 *     public function __construct(private array $totals) {}
 *     public function handle(object $input, Invocation $invocation): object
 *     {
 *         return (object) ['number' => $input->number, 'total' => $this->totals[$input->number]];
 *     }
 * }
 *
 * $invocation = new Invocation($ana, Budget::of(milliseconds: 1_000, resultBytes: 4_096));
 * $invoice = (new FindInvoice([42 => 2_500]))->handle((object) ['number' => 42], $invocation);
 * assert($invoice->total === 2_500);
 * ```
 *
 * References: KC-AI-007-R02, R03, R10; ADR-004; KaririCode Specification ADR-001, decision 3.
 *
 * @template I of object
 * @template-covariant O of object
 *
 * @experimental
 */
interface ToolHandler
{
    /**
     * @param I $input
     *
     * @return O
     */
    public function handle(object $input, Invocation $invocation): object;
}
