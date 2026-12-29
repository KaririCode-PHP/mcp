<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\OpenApi;

use BackedEnum;
use KaririCode\Mcp\Core\Shape;
use KaririCode\Mcp\Core\Violation;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\OpenApi\Core\Generator\GeneratedSchema;
use KaririCode\OpenApi\Core\Model\Schema;
use KaririCode\OpenApi\Enum\ScalarType;
use KaririCode\Serializer\ValueObject\JsonObject;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/**
 * Follows a class and the schema that kariricode/openapi generated from it,
 * side by side, and binds the two. The names, the bounds and the descriptions
 * are those of the schema, and the types are those of PHP. A type or a rule
 * that one side has and the other could not keep is refused here, when the
 * application registers its tools.
 *
 * Preconditions: $generated is the schema of the class that is read.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; reflection loads classes through the autoloader.
 *
 * Example:
 *
 *     new TypeReader(new SchemaGenerator()->generate(NewInvoice::class))->read(NewInvoice::class);
 *
 * References: ADR-004; kariricode/openapi, SchemaGenerator.
 *
 * @internal
 */
final readonly class TypeReader
{
    /** What a person or a model reads. It is published, and nothing checks it. */
    private const array ANNOTATIONS = ['title', 'description', 'examples', 'deprecated'];

    /** The rules that are checked, for each type of PHP. */
    private const array RULES = [
        'string' => ['type', 'minLength', 'maxLength', 'pattern'],
        'int' => ['type', 'minimum', 'maximum'],
        'float' => ['type', 'minimum', 'maximum'],
        'bool' => ['type'],
        'array' => ['type', 'items'],
    ];

    /** @var array<string, string> the component of each class */
    private array $components;

    public function __construct(private GeneratedSchema $generated)
    {
        $this->components = array_flip($generated->origins);
    }

    /**
     * @template C of object
     *
     * @param class-string<C> $class
     * @param list<string>    $inside the classes that this one is a part of
     *
     * @throws UnsupportedTypeException
     *
     * @return Binding<C, JsonObject>
     */
    public function read(string $class, array $inside = []): Binding
    {
        $reflection = new ReflectionClass($class);
        $schema = $this->generated->components[$this->components[$class] ?? ''] ?? null;

        if ($schema === null || !$reflection->isInstantiable()) {
            throw UnsupportedTypeException::notBuildable($class);
        }

        if (in_array(needle: $class, haystack: $inside, strict: true)) {
            throw UnsupportedTypeException::containingItself($class);
        }

        // A by-value path keeps siblings independent without unpacking every ancestor.
        $inside[] = $class;
        $fields = $this->fields(class: $reflection, schema: $schema, inside: $inside);

        return new Binding(
            shape: Shape::closed(array_map(static fn(Field $field): Shape => $field->type->shape, $fields), $schema->keywords['required'] ?? [])->described(self::annotations($schema)),
            toPhp: static fn(mixed $value): object => self::build(class: $class, fields: $fields, value: $value),
            toJson: static fn(mixed $value, string $path): JsonObject => self::dump(class: $class, fields: $fields, value: $value, path: $path),
        );
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string>            $inside
     *
     * @return array<array-key, Field> by the name in JSON
     */
    private function fields(ReflectionClass $class, Schema $schema, array $inside): array
    {
        $fields = [];

        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $where = $class->getName() . '::$' . $parameter->getName();
            $property = self::property($class, $parameter) ?? throw UnsupportedTypeException::parameterWithoutProperty($where);
            $attribute = ($property->getAttributes(Property::class)[0] ?? null)?->newInstance();
            $name = $attribute->name ?? $property->getName();
            $declared = $schema->keywords['properties'][$name] ?? throw UnsupportedTypeException::leftOutOfTheSchema($where);
            $fields[$name] = new Field($property->getName(), $this->type(property: $property, schema: $declared, items: $attribute?->items, inside: $inside));
        }

        return count($fields) === count($schema->keywords['properties'] ?? [])
            ? $fields
            : throw UnsupportedTypeException::propertyWithoutParameter($class->getName());
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function property(ReflectionClass $class, ReflectionParameter $parameter): ?ReflectionProperty
    {
        $property = $parameter->isPromoted() ? $class->getProperty($parameter->getName()) : null;

        return $property?->isPublic() === true ? $property : null;
    }

    /**
     * @param list<string> $inside
     *
     * @return Binding<mixed, mixed>
     */
    private function type(ReflectionProperty $property, Schema $schema, string|ScalarType|null $items, array $inside): Binding
    {
        $where = $property->getDeclaringClass()->getName() . '::$' . $property->getName();
        $type = $property->getType();

        if (!$type instanceof ReflectionNamedType) {
            throw UnsupportedTypeException::severalTypes($where);
        }

        // PHP 8.5 has the class here already, and PHP 8.4 still has the word.
        $name = $type->getName() === 'self' ? $property->getDeclaringClass()->getName() : $type->getName();
        $binding = $name === 'array'
            ? $this->listOf(items: $items, schema: $schema, where: $where, inside: $inside)
            : $this->named(type: $name, schema: $schema, where: $where, inside: $inside);

        return ($type->allowsNull() ? $binding->orNull() : $binding)->described(self::annotations($schema));
    }

    /**
     * @param list<string> $inside
     *
     * @return Binding<mixed, mixed>
     */
    private function named(string $type, Schema $schema, string $where, array $inside): Binding
    {
        self::checkRules(type: $type, schema: $schema, where: $where);
        $rules = $schema->keywords;

        return match (true) {
            $type === 'string' => Binding::same(Shape::text(least: $rules['minLength'] ?? 0, most: $rules['maxLength'] ?? null, pattern: $rules['pattern'] ?? null)),
            $type === 'int' => self::integer(least: $rules['minimum'] ?? -Shape::MOST, most: $rules['maximum'] ?? Shape::MOST, where: $where),
            $type === 'float' => self::number(Shape::number($rules['minimum'] ?? null, $rules['maximum'] ?? null)),
            $type === 'bool' => Binding::same(Shape::flag()),
            is_subclass_of($type, BackedEnum::class) => self::choice($type, $where),
            class_exists($type) => $this->read($type, $inside),
            default => throw UnsupportedTypeException::unknownType($where),
        };
    }

    /**
     * @return Binding<mixed, mixed>
     */
    private static function integer(int|float $least, int|float $most, string $where): Binding
    {
        if (!is_int($least) || !is_int($most) || $least < -Shape::MOST || $most > Shape::MOST) {
            throw UnsupportedTypeException::boundsOutOfReach($where);
        }

        return new Binding(
            shape: Shape::integer($least, $most),
            toPhp: Shape::plain(...),
            toJson: static fn(mixed $value): mixed => $value,
        );
    }

    /**
     * @return Binding<mixed, mixed>
     */
    private static function number(Shape $shape): Binding
    {
        return new Binding(
            shape: $shape,
            toPhp: static fn(mixed $value): mixed => is_int($value) ? (float) $value : $value,
            toJson: static fn(mixed $value): mixed => $value,
        );
    }

    /**
     * @param list<string> $inside
     *
     * @return Binding<mixed, mixed>
     */
    private function listOf(string|ScalarType|null $items, Schema $schema, string $where, array $inside): Binding
    {
        self::checkRules(type: 'array', schema: $schema, where: $where);
        $of = $schema->keywords['items'] ?? null;

        if ($items === null || $of === null) {
            throw UnsupportedTypeException::listWithoutItems($where);
        }

        $item = $this->named(type: $items instanceof ScalarType ? self::scalar($items) : $items, schema: $of, where: "{$where}[]", inside: $inside);

        return new Binding(
            shape: Shape::listOf($item->shape),
            toPhp: static fn(mixed $value): array => array_map($item->toPhp, is_array($value) ? $value : []),
            toJson: static fn(mixed $value, string $path): mixed => is_array($value)
                ? array_map(static fn(mixed $one): mixed => ($item->toJson)($one, "{$path}[]"), $value)
                : $value,
        );
    }

    private static function scalar(ScalarType $type): string
    {
        return match ($type) {
            ScalarType::String => 'string',
            ScalarType::Integer => 'int',
            ScalarType::Number => 'float',
            ScalarType::Boolean => 'bool',
        };
    }

    /**
     * @param class-string<BackedEnum> $enum
     *
     * @return Binding<mixed, mixed>
     */
    private static function choice(string $enum, string $where): Binding
    {
        $values = array_map(static fn(BackedEnum $case): int|string => $case->value, $enum::cases());

        if (array_any($values, static fn(int|string $value): bool => is_int($value) && abs($value) > Shape::MOST)) {
            throw UnsupportedTypeException::valuesOutOfReach($where);
        }

        return new Binding(
            shape: Shape::oneOf($values),
            toPhp: static fn(mixed $value): mixed => array_find($enum::cases(), static fn(BackedEnum $case): bool => $case->value === Shape::plain($value)),
            toJson: static fn(mixed $value): mixed => $value instanceof $enum ? $value->value : $value,
        );
    }

    /**
     * A rule that is published and not checked would let the two sides differ.
     */
    private static function checkRules(string $type, Schema $schema, string $where): void
    {
        $other = array_values(array_diff(array_keys($schema->keywords), self::ANNOTATIONS, self::RULES[$type] ?? ['$ref', 'anyOf']));

        if ($other !== []) {
            throw UnsupportedTypeException::uncheckedKeywords($where, $other);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function annotations(Schema $schema): array
    {
        return array_intersect_key($schema->keywords, array_flip(self::ANNOTATIONS));
    }

    /**
     * @template C of object
     *
     * @param class-string<C>         $class
     * @param array<array-key, Field> $fields
     *
     * @return C
     */
    private static function build(string $class, array $fields, mixed $value): object
    {
        $members = $value instanceof JsonObject ? $value->members : [];
        $given = array_intersect_key($fields, $members);
        $arguments = array_combine(
            array_map(static fn(Field $field): string => $field->property, $given),
            array_map(static fn(Field $field, int|string $name): mixed => ($field->type->toPhp)($members[$name]), $given, array_keys($given)),
        );

        return new ReflectionClass($class)->newInstance(...$arguments);
    }

    /**
     * Every public property of the object is looked at, not only those of the
     * type: what a subclass adds may not leave in silence.
     *
     * @param class-string            $class
     * @param array<array-key, Field> $fields
     *
     * @throws InvalidResultException
     */
    private static function dump(string $class, array $fields, mixed $value, string $path): JsonObject
    {
        if (!is_object($value) || !$value instanceof $class) {
            throw InvalidResultException::doesNotFit(new Violation(field: $path, code: 'type', rule: "is not a {$class}"));
        }

        $properties = get_object_vars($value);

        if (count($properties) !== count($fields)) {
            throw InvalidResultException::doesNotFit(new Violation(field: $path, code: 'additionalProperties', rule: "has a public property that {$class} does not declare"));
        }

        $names = array_keys($fields);
        $members = array_map(static fn(Field $field, int|string $name): mixed => ($field->type->toJson)($properties[$field->property] ?? null, "{$path}.{$name}"), $fields, $names);

        return new JsonObject(array_combine($names, $members));
    }
}
