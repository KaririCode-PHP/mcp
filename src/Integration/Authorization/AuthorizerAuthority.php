<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\Authorization;

use KaririCode\Authorization\Contract\Authorizer;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;
use Override;

/**
 * The decisions of kariricode/authorization, for the tools. Each tool names
 * the action that its policy decides, and a tool that names none is denied.
 * The policy finds what the call asks in the attribute "input", in the input
 * type of the tool; the attribute is null when only the tool is asked about.
 *
 * An emergency stop is a policy that reads a state which the application can
 * change while the server runs: nothing here keeps a decision.
 *
 * Preconditions: $permissions has the name of every tool that may be used.
 *
 * Thread-safety: as safe as the authorizer.
 *
 * Side effects: those of the authorizer, its audit record above all.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Authorization\Core\LayeredAuthorizer;
 * use KaririCode\Authorization\Core\Policy\AbstractPolicy;
 * use KaririCode\Authorization\Core\PolicyRegistry;
 * use KaririCode\Authorization\Integration\LoggingBridge;
 * use KaririCode\Authorization\ValueObject\AuthorizationContext;
 * use KaririCode\Authorization\ValueObject\AuthorizationResult;
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Integration\Authorization\AuthorizerAuthority;
 * use KaririCode\Mcp\Integration\Authorization\Permission;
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
 * final class SmallInvoices extends AbstractPolicy
 * {
 *     public function appliesTo(AuthorizationContext $context): bool { return true; }
 *     public function policyName(): string { return 'small-invoices'; }
 *     protected function evaluateAction(AuthorizationContext $context): AuthorizationResult
 *     {
 *         $input = $context->attribute(AuthorizerAuthority::INPUT);   // null when only listing
 *         return $input === null || $input->total <= 10_000
 *             ? $this->granted('small enough', $context) : $this->denied('too large', $context);
 *     }
 * }
 * $audit = new LoggingBridge(static fn () => null, static fn () => null);
 * $authorizer = new LayeredAuthorizer(new PolicyRegistry(global: [new SmallInvoices()]), $audit);
 * $authority = new AuthorizerAuthority($authorizer,
 *     ['open_invoice' => new Permission('invoice.open', 'invoice')]);
 *
 * assert($authority->allows($ana, 'open_invoice', (object) ['total' => 2_500]));
 * assert(!$authority->allows($ana, 'open_invoice', (object) ['total' => 25_000]));
 * assert(!$authority->allows($ana, 'delete_invoice'));   // a tool without a permission
 * ```
 *
 * References: KC-AI-007-R04, R12; kariricode/authorization, Authorizer.
 *
 * @experimental
 */
final readonly class AuthorizerAuthority implements Authority
{
    /** The attribute in which a policy finds the input of the call. */
    public const string INPUT = 'input';

    /**
     * @param array<string, Permission> $permissions by the name of the tool
     */
    public function __construct(
        private Authorizer $authorizer,
        private array $permissions,
    ) {}

    #[Override]
    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        $permission = $this->permissions[$tool] ?? null;

        return $permission !== null && $this->authorizer->authorize(new AuthorizationContext(
            identity: $caller,
            action: $permission->action,
            resource: ResourceIdentifier::classLevel($permission->resource),
            attributes: [self::INPUT => $input],
        ))->isGranted();
    }
}
