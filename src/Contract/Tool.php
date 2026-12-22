<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A tool that the application registered: a ReadingTool or a ChangingTool.
 * There is no third one, so nobody can register a tool without saying whether
 * it has an effect.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; its handler is as safe as it says.
 *
 * Side effects: serve() has those of the handler.
 *
 * Example:
 *
 *     $registry = new ToolRegistry($findInvoice, $openInvoice);
 *
 * References: KC-AI-007-R02; ADR-003.
 *
 * @internal the two implementations are the API
 */
interface Tool
{
    public string $name { get; }

    /** Whether a call can change something, and so needs a key. */
    public bool $changes { get; }

    /** What tools/list says of the tool. */
    public JsonObject $definition { get; }

    /**
     * Reads the arguments, asks the authority about them, and only then runs
     * the handler.
     *
     * @param string|null $key the idempotency key of the call; the protocol gives one to every tool that changes something
     */
    public function serve(JsonObject $arguments, Invocation $invocation, Authority $authority, ?string $key): CallResult;
}
