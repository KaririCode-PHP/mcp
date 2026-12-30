<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Contract\Security\Identity;

/**
 * Decides whether the caller may use a tool. Nothing keeps the answer. The
 * list of tools asks about each tool without an input. Each call, and each
 * repeated call, asks again with the input that was read, before the handler,
 * the key or the result of an earlier call is touched. A tool with an effect
 * asks once more when the claim of its key returned, because a claim can wait.
 * A right that was taken away, or an emergency stop, therefore counts from the
 * next question on, and no effect starts on a yes that is older than the wait.
 *
 * Preconditions: $caller comes from the context that the host filled, and
 * never from a message. The package calls allows() with the names of its
 * parameters, so an implementation keeps them.
 *
 * Thread-safety: as the implementation says.
 *
 * Side effects: as the implementation says; a decision may be audited.
 * One that throws denies: nothing runs, and the client reads "Internal error."
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Authority;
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
 * // cashiers may look, only up to 10 000 cents may be opened
 * $authority = new class implements Authority {
 *     public function allows(Identity $caller, string $tool, ?object $input = null): bool
 *     {
 *         return $input === null || $tool !== 'open_invoice' || $input->total <= 10_000;
 *     }
 * };
 *
 * assert($authority->allows($ana, 'open_invoice'));   // is the tool listed
 * assert(!$authority->allows($ana, 'open_invoice', (object) ['total' => 25_000]));   // may it run
 * ```
 *
 * References: KC-AI-007-R02, R04, R07; ASVS 5.0 V8.2.1, V8.3.1.
 *
 * @api
 */
interface Authority
{
    /**
     * @param object|null $input what the call asks, in the input type of the tool; null when the question is about the tool alone
     */
    public function allows(Identity $caller, string $tool, ?object $input = null): bool;
}
