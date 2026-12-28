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
 * ```php
 * use KaririCode\Contract\Resilience\RateLimitDecision;
 * use KaririCode\Contract\Resilience\RateLimiter;
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Authority;
 * use KaririCode\Mcp\ValueObject\Access;
 *
 * $ana = new class implements Identity {
 *     public string $subject = 'ana';
 *     public array $roles = [], $scopes = [], $claims = ['tenant_id' => 'crato'];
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
 * $rate = new class implements RateLimiter {
 *     public function attempt(string $key, int $cost = 1): RateLimitDecision
 *     {
 *         throw new LogicException('no call is made here');
 *     }
 *     public function peek(string $key): RateLimitDecision { return $this->attempt($key); }
 *     public function reset(string $key): void {}
 * };
 * $authority = new class implements Authority {
 *     public function allows(Identity $caller, string $tool, ?object $input = null): bool
 *     {
 *         return $tool === 'find_invoice';
 *     }
 * };
 * $signedIn = $ana;   // the host looks it up again each time it is asked
 * $access = new Access(static function () use (&$signedIn): ?Identity {
 *     return $signedIn;
 * }, $authority, $rate);
 *
 * assert($access->caller()?->subject === 'ana');
 * $signedIn = null;   // the session was revoked
 * assert($access->caller() === null);
 * ```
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
