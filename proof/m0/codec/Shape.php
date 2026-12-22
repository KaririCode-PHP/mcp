<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use Closure;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * What the schema of the revision asks of a value. It has only what the
 * members of a request need, so it is not a validator of JSON Schema. A
 * broken rule comes back as text with the path of the member, in names of
 * the schema: a name that the client chose is written as "*".
 */
final readonly class Shape
{
    /**
     * @param Closure(mixed, string): ?string $rule
     */
    private function __construct(
        private Closure $rule,
    ) {}

    public static function text(): self
    {
        return new self(static fn(mixed $value, string $path): ?string => is_string($value) ? null : "{$path} is not a string");
    }

    /**
     * An id as MessageReader::id() takes it, which is narrower than the schema.
     */
    public static function id(): self
    {
        return new self(static fn(mixed $value, string $path): ?string => MessageReader::id($value) === null
            ? "{$path} is not a string or a 64-bit integer in plain digits"
            : null);
    }

    public static function oneOf(string ...$values): self
    {
        return new self(static fn(mixed $value, string $path): ?string => in_array($value, $values, strict: true)
            ? null
            : "{$path} is not one of: " . implode(', ', $values));
    }

    public static function listOf(self $item): self
    {
        return new self(static fn(mixed $value, string $path): ?string => is_array($value)
            ? array_find(array_map(static fn(mixed $member): ?string => $item->broken($member, "{$path}[]"), $value), static fn(?string $broken): bool => $broken !== null)
            : "{$path} is not an array");
    }

    /**
     * @param array<string, self> $members  what each member that the schema names has to be, when it is there
     * @param list<string>        $required the members that have to be there
     * @param self|null           $others   what any other member has to be, or null when it may be anything
     */
    public static function object(array $members = [], array $required = [], ?self $others = null): self
    {
        return new self(static function (mixed $value, string $path) use ($members, $required, $others): ?string {
            if (!$value instanceof JsonObject) {
                return "{$path} is not an object";
            }

            $missing = array_find($required, static fn(string $name): bool => !array_key_exists($name, $value->members));

            return $missing === null
                ? self::brokenMember($value->members, $path, $members, $others)
                : "{$path} has no {$missing}";
        });
    }

    /**
     * The first rule that the value breaks, or null when it has this shape.
     */
    public function broken(mixed $value, string $path): ?string
    {
        return ($this->rule)($value, $path);
    }

    /**
     * @param array<array-key, mixed> $values
     * @param array<string, self>     $members
     */
    private static function brokenMember(array $values, string $path, array $members, ?self $others): ?string
    {
        foreach ($values as $name => $value) {
            $known = $members[$name] ?? null;
            $broken = $known === null ? $others?->broken($value, "{$path}.*") : $known->broken($value, "{$path}.{$name}");

            if ($broken !== null) {
                return $broken;
            }
        }

        return null;
    }
}
