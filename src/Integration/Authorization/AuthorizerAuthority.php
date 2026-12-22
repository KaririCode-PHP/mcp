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
 *     new AuthorizerAuthority($authorizer, ['open_invoice' => new Permission('invoice.open', 'invoice')]);
 *
 * References: KC-AI-007-R04, R12; kariricode/authorization, Authorizer.
 *
 * @api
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
