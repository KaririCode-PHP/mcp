<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

/**
 * What a tool may do with the client while its call runs. A tool that keeps it
 * longer reads that the call is cancelled, and reports to nobody.
 *
 * Preconditions: none.
 *
 * Thread-safety: belongs to the one call that runs.
 *
 * Side effects: isCancelled() reads what has arrived, and never waits;
 * progress() writes to the client that asked for it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Channel;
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
 * $channel = new class implements Channel {
 *     public array $reports = [];
 *     public function isCancelled(): bool { return count($this->reports) >= 2; }
 *     public function progress(int $done, int $total): void { $this->reports[] = "$done/$total"; }
 * };
 * $invocation = new Invocation($ana, Budget::of(milliseconds: 1_000, resultBytes: 4_096), $channel);
 *
 * for ($copied = 1; $copied <= 5 && !$invocation->isCancelled(); ++$copied) {
 *     $invocation->progress($copied, 5);
 * }
 * assert($channel->reports === ['1/5', '2/5']);   // the client gave up, so the tool stopped
 * ```
 *
 * References: MCP 2026-07-28, cancellation and progress.
 *
 * @experimental
 */
interface Channel
{
    /**
     * Whether nobody waits for the answer any more.
     *
     * @phpstan-impure
     */
    public function isCancelled(): bool;

    /**
     * Says how far the call is. The protocol wants a greater $done each time,
     * so a report that is not past the last one is not sent.
     */
    public function progress(int $done, int $total): void;
}
