<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The digest of what a call asks: its tool and its arguments, as the client
 * sent them, in canonical JSON. The order of the names, the spaces and the way
 * a number is written do not change it. A default of the tool is not in it, so
 * a new version of the tool does not turn a repeated call into another one.
 *
 * Preconditions: the arguments fit the input type.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     RequestDigest::of('open_invoice', new JsonObject(['total' => 2500]));   // 64 hexadecimal digits
 *
 * References: RFC 8785; KC-AI-007-R08; ADR-005.
 *
 * @internal
 */
final readonly class RequestDigest
{
    public static function of(string $tool, JsonObject $arguments): string
    {
        return hash('sha256', CanonicalJson::of(new JsonObject(['arguments' => new JsonObject(array_map(self::doubles(...), $arguments->members)), 'name' => $tool])));
    }

    /**
     * An integer that a double does not keep fits a member of type number, and
     * the handler gets the nearest double. The digest is of that one.
     */
    private static function doubles(mixed $value): mixed
    {
        return match (true) {
            $value instanceof JsonObject => new JsonObject(array_map(self::doubles(...), $value->members)),
            is_array($value) => array_map(self::doubles(...), $value),
            is_int($value) && abs($value) > Shape::MOST => (float) $value,
            default => $value,
        };
    }
}
