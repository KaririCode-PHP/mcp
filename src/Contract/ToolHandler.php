<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\Invocation;

/**
 * What a tool does, as a named class. By itself it is a tool that reads; one
 * that changes something is an EffectHandler, which has a key.
 *
 * It runs only after the arguments fit the input type and the authority said
 * yes to them. A failure that is ClientSafe reaches the client as its
 * clientMessage(). Any other one reaches it as "Internal error."
 *
 * Preconditions: $input is of the type that the tool was registered with.
 *
 * Thread-safety: one call runs at a time.
 *
 * Side effects: those of the tool.
 *
 * Example:
 *
 *     final readonly class FindInvoice implements ToolHandler
 *     {
 *         public function handle(object $input, Invocation $invocation): Invoice { … }
 *     }
 *
 * References: KC-AI-007-R02, R03; ADR-004.
 *
 * @template I of object
 * @template-covariant O of object
 *
 * @api
 */
interface ToolHandler
{
    /**
     * @param I $input
     *
     * @return O
     */
    public function handle(object $input, Invocation $invocation): object;
}
