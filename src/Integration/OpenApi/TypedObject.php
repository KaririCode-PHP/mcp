<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\OpenApi;

use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\OpenApi\Core\Generator\SchemaGenerator;
use KaririCode\OpenApi\Exception\OpenApiException;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;

/**
 * A class as a type of a tool. Its schema is the one that kariricode/openapi
 * generates, with the root in its place and every object closed.
 *
 * The class is immutable data: its constructor takes every public property.
 * A property is text, an integer, a number, true or false, an enum with
 * values, another such class or a list of any of these, with null beside it or
 * not. #[Property] gives it bounds, a pattern and a description. Any other
 * type or rule is refused when the tool is registered.
 *
 * Preconditions: the class can be loaded.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; of() loads the classes that the type names.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\OpenApi\Attribute\Property;
 * use KaririCode\Serializer\Core\CanonicalJson;
 * use KaririCode\Serializer\ValueObject\JsonObject;
 *
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(
 *         #[Property(description: 'As printed.', minimum: 1)]
 *         public int $number,
 *     ) {}
 * }
 * $type = TypedObject::of(InvoiceNumber::class);
 * $invoice = $type->read(new JsonObject(['number' => 42]));
 *
 * assert($invoice instanceof InvoiceNumber && $invoice->number === 42);
 * assert(CanonicalJson::of($type->write($invoice)) === '{"number":42}');
 * assert(str_contains(CanonicalJson::of($type->schema), '"additionalProperties":false'));
 * ```
 *
 * References: KC-AI-007-R03, R10; ADR-004.
 *
 * @template T of object
 *
 * @implements ToolType<T>
 *
 * @experimental
 */
final readonly class TypedObject implements ToolType
{
    public JsonObject $schema;

    /**
     * @param Binding<T, JsonObject> $binding
     */
    private function __construct(private Binding $binding)
    {
        $this->schema = $binding->shape->schema;
    }

    /**
     * @template C of object
     *
     * @param class-string<C> $class
     *
     * @throws UnsupportedTypeException for a type that the schema and the reader cannot both express
     *
     * @return self<C>
     */
    public static function of(string $class): self
    {
        try {
            return new self(new TypeReader(new SchemaGenerator()->generate($class))->read($class));
        } catch (OpenApiException $refused) {
            throw UnsupportedTypeException::withoutSchema($class, $refused);
        }
    }

    #[Override]
    public function read(JsonObject $value): object
    {
        $broken = $this->binding->shape->broken($value, 'arguments');

        return $broken === null ? ($this->binding->toPhp)($value) : throw RefusedValueException::doesNotFit($broken);
    }

    #[Override]
    public function write(object $value): JsonObject
    {
        $json = ($this->binding->toJson)($value, 'result');
        $broken = $this->binding->shape->broken($json, 'result');

        return $broken === null ? $json : throw InvalidResultException::doesNotFit($broken);
    }
}
