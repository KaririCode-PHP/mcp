<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The tools that the application registered. A name selects one of them or
 * nothing: it never becomes a class, a method or a path.
 */
interface ToolSet
{
    /**
     * @return list<JsonObject> the definitions, always in the same order
     */
    public function definitions(): array;

    public function has(string $name): bool;

    /**
     * @return list<string> the client capabilities the tool cannot work without
     */
    public function requires(string $name): array;

    /**
     * @return JsonObject the members of a CallToolResult: content, isError and structuredContent
     */
    public function call(string $name, Call $call): JsonObject;
}
