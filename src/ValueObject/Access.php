<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use Closure;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;

/**
 * Who calls, what it may call, and how often. The host finds the identity each
 * time that it is asked, because the process lives as long as its client: one
 * that was read once would keep the rights that it had then. Without one, or
 * with an anonymous one, no tool exists.
 *
 * Preconditions: $identity checks the credential when it is called, and gives
 * an instance that no other call has; one that fails denies the message.
 *
 * Thread-safety: as safe as the parts.
 *
 * Side effects: none; it holds the parts.
 *
 * Example:
 *
 *     new Access(static fn(): ?Identity => $clients->identityOf($credential), new AuthorizerAuthority($authorizer, $permissions), $rateLimiter);
 *
 * References: KC-AI-007-R04, R07, R09; ASVS 5.0 V8.3.1.
 *
 * @api
 */
final readonly class Access
{
    /**
     * @param Closure(): ?Identity $identity who the client is now
     */
    public function __construct(
        private Closure $identity,
        public Authority $authority,
        public RateLimiter $rate,
    ) {}

    public function caller(): ?Identity
    {
        $caller = ($this->identity)();

        return $caller === null || $caller->isAnonymous() ? null : $caller;
    }
}
