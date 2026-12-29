<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Mcp\Core\Shape;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * What a tools/call asks for.
 *
 * @internal
 */
final readonly class CallParams
{
    private function __construct(
        public string $name,
        public JsonObject $arguments,
    ) {}

    /**
     * @return self|Failure the params, or the answer that refuses the request
     */
    public static function of(Request $request): self|Failure
    {
        $members = $request->params->members;
        $name = $members['name'] ?? null;
        $arguments = array_key_exists('arguments', $members) ? $members['arguments'] : new JsonObject();

        if (!is_string($name)) {
            return Failure::invalidParams($request->id, 'name is not a string');
        }

        if (!$arguments instanceof JsonObject) {
            return Failure::invalidParams($request->id, 'arguments is not an object');
        }

        $broken = self::shape()->broken($request->params, 'params');

        return $broken === null ? new self($name, $arguments) : Failure::invalidParams($request->id, $broken->message);
    }

    /**
     * What the schema says of the members that answer a question of the
     * server. This one never asks, so it only looks at their outer shape.
     */
    private static function shape(): Shape
    {
        return Shape::object(['requestState' => Shape::text(), 'inputResponses' => Shape::object(others: Shape::object())]);
    }
}
