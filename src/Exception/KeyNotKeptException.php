<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * The key of an operation cannot be kept with its effect. Thrown inside the
 * transaction, it undoes the effect.
 *
 * One final class per failure (KaririCode Specification 4.11.0 §8.4): code
 * MCP_5660. Its private constructor fixes the code, and each named constructor
 * states one rule.
 *
 * Preconditions: built only by its named constructors.
 *
 * Thread-safety: an exception, created for each failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Idempotency\Core\Idempotency;
 * use KaririCode\Idempotency\Core\Store\InMemoryStore;
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\Exception\KeyNotKeptException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\Integration\Idempotency\OnceInTransaction;
 * use KaririCode\Mcp\ValueObject\Invocation;
 *
 * $handler = new class implements ToolHandler {
 *     public function handle(object $input, Invocation $invocation): object { return $input; }
 * };
 *
 * try {
 *     // the in-memory store commits by itself, apart from the effect of the tool
 *     $idempotency = new Idempotency(new InMemoryStore());
 *     new OnceInTransaction($handler, $idempotency, static fn (Closure $work) => $work());
 * } catch (KeyNotKeptException $refused) {
 *     assert($refused->errorCode === McpCode::KeyNotKept);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R08; ADR-005.
 *
 * @experimental
 */
final class KeyNotKeptException extends ConfigurationException implements McpException
{
    private function __construct(
        string $message,
        /** The claim that names no tenant; null when something else is wrong. */
        public readonly ?string $claim = null,
    ) {
        parent::__construct(errorCode: McpCode::KeyNotKept, message: $message);
    }

    public static function storeOutsideTheTransaction(): self
    {
        return new self('The key of a tool is kept in the transaction of its effect, and this store commits by itself: use a transactional one.');
    }

    public static function callerWithoutTenant(string $claim): self
    {
        return new self('The identity of the caller names no tenant, so its keys would have none.', $claim);
    }

    public static function claimLost(): self
    {
        return new self('The call no longer holds the key, so neither its effect nor its result is kept under it.');
    }
}
