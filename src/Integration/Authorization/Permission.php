<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\Authorization;

/**
 * The action, and the type of resource, that a tool asks the authorizer for.
 *
 * Preconditions: a policy of the application decides the pair.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Integration\Authorization\Permission;
 *
 * $permissions = ['open_invoice' => new Permission(action: 'invoice.open', resource: 'invoice')];
 *
 * assert($permissions['open_invoice']->action === 'invoice.open');
 * assert($permissions['open_invoice']->resource === 'invoice');
 * ```
 *
 * References: KC-AI-007-R04.
 *
 * @experimental
 */
final readonly class Permission
{
    public function __construct(
        public string $action,
        public string $resource,
    ) {}
}
