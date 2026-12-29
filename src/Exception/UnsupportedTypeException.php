<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;
use Throwable;

/**
 * A type that its schema and its reader cannot both express. The tool is not
 * registered, so the difference never waits for a call.
 *
 * One final class per failure (KaririCode Specification 4.11.0 §8.4): code
 * MCP_5601. Its private constructor fixes the code, and each named constructor
 * states one rule.
 *
 * Preconditions: built only by its named constructors.
 *
 * Thread-safety: an exception, created for each failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\Exception\UnsupportedTypeException;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 *
 * final readonly class Booking
 * {
 *     public function __construct(public DateTimeImmutable $at) {}
 * }
 *
 * try {
 *     TypedObject::of(Booking::class);   // no schema and reader can agree on this type
 * } catch (UnsupportedTypeException $refused) {
 *     assert($refused->errorCode === McpCode::UnsupportedType);
 *     assert($refused->type === 'Booking::$at' && $refused->keywords === ['type', 'format']);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KC-AI-007-R03; ADR-004.
 *
 * @experimental
 */
final class UnsupportedTypeException extends ConfigurationException implements McpException
{
    /**
     * @param list<string> $keywords
     */
    private function __construct(
        string $message,
        /** What is refused: a class, a property as App\Invoice::$number, or the pattern of one. */
        public readonly string $type,
        /** The keywords of JSON Schema that nothing here checks; empty when something else is wrong. */
        public readonly array $keywords = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(errorCode: McpCode::UnsupportedType, message: $message, previous: $previous);
    }

    public static function notBuildable(string $type): self
    {
        return new self('A type of a tool is a class that can be built, with a public constructor.', $type);
    }

    public static function containingItself(string $type): self
    {
        return new self('A type of a tool does not contain itself, because its schema would have no end.', $type);
    }

    /** The cause says why kariricode/openapi has none. */
    public static function withoutSchema(string $type, Throwable $cause): self
    {
        return new self(message: 'A type of a tool is a class that kariricode/openapi has a schema for.', type: $type, previous: $cause);
    }

    public static function parameterWithoutProperty(string $type): self
    {
        return new self('Each parameter of the constructor is a public property.', $type);
    }

    public static function propertyWithoutParameter(string $type): self
    {
        return new self('The constructor takes every public property.', $type);
    }

    public static function leftOutOfTheSchema(string $type): self
    {
        return new self('No parameter of the constructor is left out of the schema.', $type);
    }

    public static function severalTypes(string $type): self
    {
        return new self('A property has one type, with null beside it or not.', $type);
    }

    public static function unknownType(string $type): self
    {
        return new self('A property is text, an integer, a number, true or false, a list, an enum with values or a class.', $type);
    }

    public static function listWithoutItems(string $type): self
    {
        return new self('A list says what its items are, with #[Property(items: …)].', $type);
    }

    public static function boundsOutOfReach(string $type): self
    {
        return new self('The bounds of an integer are integers that every JSON reader keeps, up to 9007199254740991.', $type);
    }

    public static function valuesOutOfReach(string $type): self
    {
        return new self('The values of an enum are texts, or integers that every JSON reader keeps, up to 9007199254740991.', $type);
    }

    /**
     * @param list<string> $keywords
     */
    public static function uncheckedKeywords(string $type, array $keywords): self
    {
        return new self(message: 'The schema of a property has only keywords that are checked here.', type: $type, keywords: $keywords);
    }

    public static function patternWithTwoMeanings(string $pattern): self
    {
        return new self('A pattern means the same in PCRE and in ECMA-262: list the characters of each class, and escape only what has a meaning.', $pattern);
    }

    public static function repeatedGroupInALongText(string $pattern): self
    {
        return new self('A pattern that repeats a group is for texts of at most 10000 characters.', $pattern);
    }
}
