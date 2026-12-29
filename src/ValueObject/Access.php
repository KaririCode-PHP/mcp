<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use Closure;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;
use Override;

/**
 * Who calls, what it may call, and how often. The host finds the identity each
 * time that it is asked, because the process lives as long as its client: one
 * that was read once would keep the rights that it had then. Without one, or
 * with an anonymous one, no tool exists.
 *
 * It is the authority of a call too: allows() finds the caller again, refuses
 * another person or another tenant than the one that made the call, and asks
 * the authority of the application about the identity of now.
 *
 * A caller is a person of a tenant. The rate is counted for both, under a key
 * such as mcp:["acme","ana"], so one limiter can serve many processes.
 *
 * Preconditions: $identity checks the credential when it is called, and gives
 * an instance that no other call has; one that fails denies the message. It is
 * called up to four times for a call with an effect, so it has to be quick.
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
 * assert($access->caller()?->subject === 'ana' && Access::tenantOf($ana) === 'acme');
 * assert($access->allows($ana, 'find_invoice'));
 * $signedIn = null;   // the session was revoked
 * assert($access->caller() === null && !$access->allows($ana, 'find_invoice'));
 * ```
 *
 * References: KC-AI-007-R04, R07, R09; ADR-008; ASVS 5.0 V8.3.1.
 *
 * @experimental
 */
final readonly class Access implements Authority
{
    /** The claim that names the tenant of an identity, unless the application says another one. */
    public const string TENANT_CLAIM = 'tenant_id';

    /**
     * @param Closure(): ?Identity $identity who the client is now
     */
    public function __construct(
        private Closure $identity,
        public Authority $authority,
        public RateLimiter $rate,
        public string $tenantClaim = self::TENANT_CLAIM,
    ) {}

    /** The tenant that the claim names, a text of 1 to 128 characters, or null when it names none. */
    public static function tenantOf(Identity $caller, string $claim = self::TENANT_CLAIM): ?string
    {
        /** @var mixed $tenant Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $tenant = $caller->claim($claim);

        return is_string($tenant) && preg_match('/\A.{1,128}\z/su', $tenant) === 1 ? $tenant : null;
    }

    /**
     * Who the client is now, or null when that is nobody. An identity whose
     * tenant claim is there and names no tenant is nobody: as a person without
     * a tenant, two tenants would share one rate and one name in the log.
     */
    public function caller(): ?Identity
    {
        $caller = ($this->identity)();

        return $caller === null || $caller->isAnonymous() || ($caller->claim($this->tenantClaim) !== null && self::tenantOf($caller, $this->tenantClaim) === null)
            ? null
            : $caller;
    }

    /** Whether the one that made the call is still the caller, and may make it now. */
    #[Override]
    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        $now = $this->caller();

        return $now !== null
            && $now->subject === $caller->subject
            && self::tenantOf($now, $this->tenantClaim) === self::tenantOf($caller, $this->tenantClaim)
            && $this->authority->allows(caller: $now, tool: $tool, input: $input);
    }
}
