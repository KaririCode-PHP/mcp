<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Contract\Security\Identity;

/**
 * Decides whether the caller may use a tool. Nothing keeps the answer. The
 * list of tools asks about each tool without an input. Each call, and each
 * repeated call, asks again with the input that was read, before the handler,
 * the key or the result of an earlier call is touched. A right that was taken
 * away, or an emergency stop, therefore counts from the next question on.
 *
 * Preconditions: $caller comes from the context that the host filled, and
 * never from a message.
 *
 * Thread-safety: as the implementation says.
 *
 * Side effects: as the implementation says; a decision may be audited.
 * One that throws denies: nothing runs, and the client reads "Internal error."
 *
 * Example:
 *
 *     $authority->allows($caller, 'find_invoice');          // is the tool listed
 *     $authority->allows($caller, 'find_invoice', $input);  // may this call run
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
