<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;

/**
 * Who calls, what it may call, and how often. The identity comes from the
 * context that the host filled before the first message. Without one, or with
 * an anonymous one, no tool exists.
 *
 * Preconditions: the host checked the credential of the identity.
 *
 * Thread-safety: as safe as the parts.
 *
 * Side effects: none; it holds the parts.
 *
 * Example:
 *
 *     $context->store(Identity::class, $identity);
 *     new Access($context, new AuthorizerAuthority($authorizer, $permissions), $rateLimiter);
 *
 * References: KC-AI-007-R04, R07, R09; ASVS 5.0 V8.3.1.
 *
 * @api
 */
final readonly class Access
{
    public function __construct(
        private ContextStorage $context,
        public Authority $authority,
        public RateLimiter $rate,
    ) {}

    public function caller(): ?Identity
    {
        $caller = $this->context->find(Identity::class);

        return $caller === null || $caller->isAnonymous() ? null : $caller;
    }
}
