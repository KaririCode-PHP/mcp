<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The tools behind the protocol, as the caller of this moment sees them. A
 * name selects one of them or nothing: it never becomes a class, a method or
 * a path.
 *
 * @internal
 */
interface ToolSet
{
    /**
     * @return list<JsonObject> the definitions, always in the same order
     */
    public function definitions(): array;

    /**
     * @param string|null $trace the trace of the call, for the record of one to a tool that the caller does not have
     */
    public function has(string $name, ?string $trace): bool;

    /**
     * @return list<string> the client capabilities the tool cannot work without
     */
    public function requires(string $name): array;

    /** Whether a call to the tool needs an idempotency key. */
    public function changes(string $name): bool;

    /**
     * @return JsonObject|null the members of a CallToolResult: content, isError and structuredContent; null when the caller has no such tool any more
     */
    public function call(string $name, Call $call): ?JsonObject;
}
