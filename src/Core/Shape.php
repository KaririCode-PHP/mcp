<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use Closure;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * What a JSON Schema asks of a value, in two forms made together: the schema,
 * and the rule that runs. It has only what the types of a tool and the members
 * of a request need, so it is not a validator of JSON Schema. A broken rule
 * comes back with the path of the member, in names of the schema: a name that
 * the client chose is written as "*".
 *
 * Preconditions: a value comes from StrictJsonReader, which keeps {} apart
 * from [], or from ToolType::write().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $shape = Shape::closed(['number' => Shape::integer(least: 1)], required: ['number']);
 *     $shape->schema;                                             // {"type":"object","properties":{"number":…},"required":["number"],"additionalProperties":false}
 *     $shape->broken(new JsonObject(['number' => 0]), 'input')?->message;   // input.number is less than 1
 *
 * References: JSON Schema 2020-12 validation §6; RFC 7493 §2.2; ADR-004.
 *
 * @internal
 */
final readonly class Shape
{
    /** The largest integer that every JSON reader keeps, because a double does. */
    public const int MOST = 9_007_199_254_740_991;

    /**
     * The patterns that mean the same in PCRE and in ECMA-262, where JSON
     * Schema takes them from: literals, classes that list their characters,
     * plain groups, alternatives, anchors and quantifiers.
     */
    private const string PORTABLE = '~\A(?:[^\\\\^$.*+?()\[\]{}|]|\\\\[\\\\^$.*+?()\[\]{}|/]|[\^$|)]|\((?![?*])|\(\?:|\[\^?+(?:[^\\\\\[\]]|\\\\[\\\\^$.*+?()\[\]{}|/-])+\]|(?:[*+?]|\{\d+(?:,\d*)?\})\??(?![*+?{]))*+\z~u';

    /**
     * The characters of a text whose pattern repeats a group. PCRE keeps
     * something for each repetition, up to a limit of its own that no heavy
     * pattern of the tests reaches with these.
     */
    private const int LONGEST = 10_000;

    /**
     * @param Closure(mixed, string): ?Violation $rule
     */
    private function __construct(
        public JsonObject $schema,
        private Closure $rule,
    ) {}

    /**
     * @throws UnsupportedTypeException for a pattern that another reader of the schema could understand in another way
     */
    public static function text(int $least = 0, ?int $most = null, ?string $pattern = null): self
    {
        $expression = $pattern === null ? null : self::expression($pattern);
        $most = $pattern === null ? $most : self::longest($pattern, $most);
        $schema = ['type' => 'string', 'minLength' => $least, 'maxLength' => $most, 'pattern' => $pattern];

        return new self(self::schema($schema, omit: ['minLength' => 0]), static fn(mixed $value, string $path): ?Violation => match (true) {
            !is_string($value) => new Violation(field: $path, code: 'type', rule: 'is not a string'),
            $least > 0 && self::length($value) < $least => new Violation(field: $path, code: 'minLength', rule: "has less than {$least} characters"),
            $most !== null && self::length($value) > $most => new Violation(field: $path, code: 'maxLength', rule: "has more than {$most} characters"),
            $expression !== null => match (self::matches($expression, $value)) {
                true => null,
                false => new Violation(field: $path, code: 'pattern', rule: "does not match {$pattern}"),
                null => new Violation(field: $path, code: 'pattern', rule: "cannot be checked against {$pattern}"),
            },
            default => null,
        });
    }

    /**
     * An integer that every reader keeps. JSON Schema counts 1.0 as one, and
     * so does this: canonical JSON writes both as 1.
     */
    public static function integer(int $least = -self::MOST, int $most = self::MOST): self
    {
        return new self(self::schema(['type' => 'integer', 'minimum' => $least, 'maximum' => $most]), static fn(mixed $value, string $path): ?Violation => match (true) {
            !is_int($value) && !(is_float($value) && floor($value) === $value) => new Violation(field: $path, code: 'type', rule: 'is not an integer'),
            default => self::outside(value: $value, least: $least, most: $most, path: $path),
        });
    }

    /**
     * A number is the double that is nearest to it, for the reader of the schema
     * and here, so it is compared as one.
     */
    public static function number(int|float|null $least = null, int|float|null $most = null): self
    {
        return new self(self::schema(['type' => 'number', 'minimum' => $least, 'maximum' => $most]), static fn(mixed $value, string $path): ?Violation => match (true) {
            !is_int($value) && !(is_float($value) && is_finite($value)) => new Violation(field: $path, code: 'type', rule: 'is not a number'),
            default => self::outside(value: (float) $value, least: $least, most: $most, path: $path),
        });
    }

    public static function flag(): self
    {
        return new self(self::schema(['type' => 'boolean']), static fn(mixed $value, string $path): ?Violation => is_bool($value) ? null : new Violation(field: $path, code: 'type', rule: 'is not true or false'));
    }

    /**
     * An id as MessageReader::id() takes it, which is narrower than the schema.
     */
    public static function id(): self
    {
        return new self(self::schema(['type' => ['string', 'integer']]), static fn(mixed $value, string $path): ?Violation => is_int($value) || is_string($value)
            ? null
            : new Violation(field: $path, code: 'type', rule: 'is not a string or a 64-bit integer in plain digits'));
    }

    /**
     * @param list<int|string> $values
     */
    public static function oneOf(array $values): self
    {
        return new self(self::schema(['enum' => $values]), static fn(mixed $value, string $path): ?Violation => in_array(needle: self::plain($value), haystack: $values, strict: true)
            ? null
            : new Violation(field: $path, code: 'enum', rule: 'is not one of: ' . implode(', ', $values)));
    }

    /**
     * The value, with a number like 1.0 as the integer that it is. A float that
     * is larger than every integer here stays what it is: PHP would cast it to
     * any integer at all.
     */
    public static function plain(mixed $value): mixed
    {
        return is_float($value) && floor($value) === $value && abs($value) <= self::MOST ? (int) $value : $value;
    }

    public static function listOf(self $item): self
    {
        return new self(self::schema(['type' => 'array', 'items' => $item->schema]), static fn(mixed $value, string $path): ?Violation => is_array($value) && array_is_list($value)
            ? self::brokenItem(items: $value, item: $item, path: $path)
            : new Violation(field: $path, code: 'type', rule: 'is not an array'));
    }

    /**
     * An object that takes other names too, as the metadata of a request does.
     *
     * @param array<array-key, self> $members  what each member that the schema names has to be, when it is there
     * @param list<string>           $required the members that have to be there
     * @param self|null              $others   what any other member has to be, or null when it may be anything
     */
    public static function object(array $members = [], array $required = [], ?self $others = null): self
    {
        $schema = self::members(members: $members, required: $required, others: ['additionalProperties' => $others?->schema]);

        return new self($schema, static fn(mixed $value, string $path): ?Violation => self::missing(value: $value, required: $required, path: $path)
            ?? self::brokenMember(value: $value, members: $members, others: $others, path: $path));
    }

    /**
     * An object that takes the names it declares, and no other.
     *
     * @param array<array-key, self> $members
     * @param list<string>           $required
     */
    public static function closed(array $members = [], array $required = []): self
    {
        $schema = self::members(members: $members, required: $required, others: ['additionalProperties' => false]);
        $names = $members === [] ? 'it takes none' : 'it takes: ' . implode(', ', array_keys($members));

        return new self($schema, static fn(mixed $value, string $path): ?Violation => self::missing(value: $value, required: $required, path: $path)
            ?? (self::undeclared($value, $members) ? new Violation(field: $path, code: 'additionalProperties', rule: "has a name that is not declared; {$names}") : self::brokenMember(value: $value, members: $members, others: null, path: $path)));
    }

    /** The same value, or null. */
    public function orNull(): self
    {
        $null = new JsonObject(['type' => 'null']);

        return new self(new JsonObject(['anyOf' => [$this->schema, $null]]), fn(mixed $value, string $path): ?Violation => $value === null ? null : $this->broken($value, $path));
    }

    /**
     * The same rule, with what a person or a model reads about it.
     *
     * @param array<string, mixed> $annotations
     */
    public function described(array $annotations): self
    {
        return new self(new JsonObject([...$this->schema->members, ...$annotations]), $this->rule);
    }

    /**
     * The first rule that the value breaks, or null when it has this shape.
     */
    public function broken(mixed $value, string $path): ?Violation
    {
        return ($this->rule)($value, $path);
    }

    private static function outside(int|float $value, int|float|null $least, int|float|null $most, string $path): ?Violation
    {
        return match (true) {
            $least !== null && $value < $least => new Violation(field: $path, code: 'minimum', rule: "is less than {$least}"),
            $most !== null && $value > $most => new Violation(field: $path, code: 'maximum', rule: "is more than {$most}"),
            default => null,
        };
    }

    /** The characters of the text, as JSON Schema counts them, and not its bytes. */
    private static function length(string $value): int
    {
        return strlen($value) - (int) preg_match_all('/[\x80-\xBF]/', $value);
    }

    /** What a text under this pattern can have, for the schema and here. */
    private static function longest(string $pattern, ?int $most): ?int
    {
        // Without what is escaped and the classes, a parenthesis is the end of a group.
        if (preg_match('/\)(?:[*+]|\{\d+,\})/', (string) preg_replace('/\\\\.|\[[^\]]*\]/su', '', $pattern)) !== 1) {
            return $most;
        }

        $most ??= self::LONGEST;

        return $most <= self::LONGEST
            ? $most
            : throw UnsupportedTypeException::repeatedGroupInALongText($pattern);
    }

    /**
     * Null when PCRE does not know. The stack of its JIT is small, and a group
     * that repeats fills it, so such a text is matched again without it. There
     * PCRE has a limit for the steps, which a pattern can waste, as ^(?:a+)+$.
     *
     * @param non-empty-string $expression
     */
    private static function matches(string $expression, string $value): ?bool
    {
        $found = preg_match($expression, $value);

        if ($found === false && preg_last_error() === PREG_JIT_STACKLIMIT_ERROR) {
            $found = preg_match('~(*NO_JIT)' . substr($expression, 1), $value);
        }

        return $found === false ? null : $found === 1;
    }

    /**
     * @return non-empty-string
     */
    private static function expression(string $pattern): string
    {
        $expression = '~' . str_replace(search: '~', replace: '\~', subject: $pattern) . '~Du';

        return preg_match(self::PORTABLE, $pattern) === 1 && @preg_match($expression, '') !== false
            ? $expression
            : throw UnsupportedTypeException::patternWithTwoMeanings($pattern);
    }

    /**
     * @param array<string, mixed> $keywords
     * @param array<string, mixed> $omit     the values that say nothing
     */
    private static function schema(array $keywords, array $omit = []): JsonObject
    {
        return new JsonObject(array_filter(array: $keywords, callback: static fn(mixed $value, string $name): bool => $value !== null && $value !== ($omit[$name] ?? null), mode: ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param array<array-key, self> $members
     * @param list<string>           $required
     * @param array<string, mixed>   $others
     */
    private static function members(array $members, array $required, array $others): JsonObject
    {
        return self::schema([
            'type' => 'object',
            'properties' => $members === [] ? null : new JsonObject(array_map(static fn(self $member): JsonObject => $member->schema, $members)),
            'required' => $required === [] ? null : $required,
            ...$others,
        ]);
    }

    /**
     * @param list<string> $required
     */
    private static function missing(mixed $value, array $required, string $path): ?Violation
    {
        if (!$value instanceof JsonObject) {
            return new Violation(field: $path, code: 'type', rule: 'is not an object');
        }

        /** @var string|null $missing Psalm 6.19 has no signature for array_find() */
        $missing = array_find($required, static fn(string $name): bool => !array_key_exists($name, $value->members));

        return $missing === null ? null : new Violation(field: $path, code: 'required', rule: "has no {$missing}");
    }

    /**
     * @param array<array-key, self> $members
     */
    private static function undeclared(mixed $value, array $members): bool
    {
        return $value instanceof JsonObject && array_diff_key($value->members, $members) !== [];
    }

    /**
     * @param list<mixed> $items
     */
    private static function brokenItem(array $items, self $item, string $path): ?Violation
    {
        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($items as $value) {
            $broken = $item->broken($value, "{$path}[]");

            if ($broken !== null) {
                return $broken;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, self> $members
     */
    private static function brokenMember(mixed $value, array $members, ?self $others, string $path): ?Violation
    {
        /** @var mixed $member Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($value instanceof JsonObject ? $value->members : [] as $name => $member) {
            $known = $members[$name] ?? null;
            $broken = $known === null ? $others?->broken($member, "{$path}.*") : $known->broken($member, "{$path}.{$name}");

            if ($broken !== null) {
                return $broken;
            }
        }

        return null;
    }
}
