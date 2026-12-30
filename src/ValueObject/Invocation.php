<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Channel;

/**
 * One call, as its tool sees it: who makes it, what it may use, and the client
 * behind it. It is over when the tool returns.
 *
 * Preconditions: $caller comes from the context of the host.
 *
 * Thread-safety: belongs to one call.
 *
 * Side effects: isCancelled() and progress() have those of Channel.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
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
 * // in the test of a handler: a caller, a budget and no client behind the call
 * $invocation = new Invocation($ana, Budget::of(milliseconds: 1_000, resultBytes: 65_536));
 * $invocation->progress(1, 2);   // nobody listens
 *
 * assert($invocation->caller->claim('tenant_id') === 'acme');
 * assert(!$invocation->isCancelled());
 * ```
 *
 * References: KC-AI-007-R04, R05, R09.
 *
 * @experimental
 */
final readonly class Invocation
{
    public function __construct(
        public Identity $caller,
        public Budget $budget,
        private ?Channel $channel = null,
    ) {}

    /**
     * Whether the client gave the call up. A tool that takes long asks between two steps, and stops.
     *
     * @phpstan-impure
     */
    public function isCancelled(): bool
    {
        return $this->channel?->isCancelled() ?? false;
    }

    /** Reports progress to a client that asked for it, and does nothing for any other. $done has to grow each time. */
    public function progress(int $done, int $total): void
    {
        $this->channel?->progress($done, $total);
    }
}
