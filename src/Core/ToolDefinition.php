<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Exception\UnencodableDataException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * What tools/list says of a tool.
 *
 * Preconditions: every text is UTF-8, and a double keeps every number.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     ToolDefinition::of($info, $input, $output, changes: false)->members['annotations'];   // {"readOnlyHint": true}
 *
 * References: MCP 2026-07-28, tools; KC-AI-007-R02.
 *
 * @internal
 */
final readonly class ToolDefinition
{
    /**
     * @param ToolType<object> $input
     * @param ToolType<object> $output
     *
     * @throws InvalidToolException for one that could not be sent, and would take the whole list with it
     */
    public static function of(ToolInfo $info, ToolType $input, ToolType $output, bool $changes): JsonObject
    {
        $definition = new JsonObject([
            'name' => $info->name,
            'description' => $info->description,
            'inputSchema' => $input->schema,
            'outputSchema' => $output->schema,
            'annotations' => new JsonObject(['readOnlyHint' => !$changes]),
        ]);

        try {
            CanonicalJson::of($definition);
        } catch (UnencodableDataException $cause) {
            throw InvalidToolException::notJson($info->name, $cause);
        }

        return $definition;
    }
}
