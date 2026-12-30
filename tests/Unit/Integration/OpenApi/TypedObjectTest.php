<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Integration\OpenApi;

use DateTimeImmutable;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\OpenApi\Attribute\Undocumented;
use KaririCode\OpenApi\Enum\ScalarType;
use KaririCode\OpenApi\Exception\OpenApiException;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

enum Size: int
{
    case Small = 1;
    case Large = 2;
}

enum Huge: int
{
    case One = 9_007_199_254_740_992;
}

enum Pure
{
    case One;
}

readonly class Part
{
    public function __construct(public Size $size, public float $weight = 0.5) {}
}

final readonly class PartWithMore extends Part
{
    public function __construct(Size $size, public string $secret = 'hunter2')
    {
        parent::__construct($size);
    }
}

final readonly class Everything
{
    /**
     * @param list<Part>   $parts
     * @param list<Size>   $sizes
     * @param list<int>    $numbers
     * @param list<string> $words
     * @param list<bool>   $flags
     * @param list<float>  $weights
     */
    public function __construct(
        #[Property(name: 'the-name', description: 'As printed.', minLength: 1, maxLength: 3, pattern: '^[a-z]*$', examples: ['abc'], deprecated: true)]
        public string $name,
        #[Property(minimum: 1, maximum: 9)]
        public int $count,
        public ?Part $main,
        #[Property(items: Part::class)]
        public array $parts = [],
        #[Property(items: Size::class)]
        public array $sizes = [],
        #[Property(items: ScalarType::Integer)]
        public array $numbers = [],
        #[Property(items: ScalarType::String)]
        public array $words = [],
        #[Property(items: ScalarType::Boolean)]
        public array $flags = [],
        #[Property(items: ScalarType::Number)]
        public array $weights = [],
        public bool $new = true,
        public ?Size $size = null,
    ) {}
}

final readonly class Nothing {}

final readonly class WithADate
{
    public function __construct(public DateTimeImmutable $at) {}
}

final readonly class WithAFormat
{
    public function __construct(#[Property(format: 'email')] public string $mail) {}
}

final readonly class WithAnOpenList
{
    /** @param array<mixed> $all */
    public function __construct(public array $all) {}
}

final readonly class WithARuleOfItsItems
{
    /** @param list<string> $words */
    public function __construct(#[Property(items: ScalarType::String, maxLength: 5)] public array $words) {}
}

final readonly class WithARuleOnAnEnum
{
    public function __construct(#[Property(maximum: 1)] public Size $size) {}
}

final readonly class WithTwoTypes
{
    public function __construct(public int|string $either) {}
}

final readonly class WithAnything
{
    public function __construct(public mixed $anything) {}
}

final readonly class WithItself
{
    public function __construct(public ?self $next) {}
}

final readonly class WithAChildOfItself
{
    public function __construct(public ?ChildOfItself $child) {}
}

final readonly class ChildOfItself
{
    public function __construct(public ?WithAChildOfItself $parent) {}
}

final readonly class WithAPureEnum
{
    public function __construct(public Pure $pure) {}
}

final readonly class WithAHugeEnum
{
    public function __construct(public Huge $huge) {}
}

final readonly class WithAHugeBound
{
    public function __construct(#[Property(maximum: 9_007_199_254_740_992)] public int $number) {}
}

final readonly class WithAHugeBoundBelow
{
    public function __construct(#[Property(minimum: -9_007_199_254_740_992)] public int $number) {}
}

final readonly class WithABoundInHalves
{
    public function __construct(#[Property(minimum: 0.5)] public int $number) {}
}

final readonly class WithAnUpperBoundInHalves
{
    public function __construct(#[Property(maximum: 1.5)] public int $number) {}
}

final readonly class WithAPrivateParameter
{
    public function __construct(public int $a, private int $b)
    {
        unset($b);
    }

    public function sum(): int
    {
        return $this->a + $this->b;
    }
}

final readonly class WithAPlainParameter
{
    public int $double;

    public function __construct(int $number)
    {
        $this->double = 2 * $number;
    }
}

final class WithAPropertyOfItsOwn
{
    public int $later = 1;

    public function __construct(public readonly int $number) {}
}

final readonly class WithASecret
{
    public function __construct(#[Undocumented] public string $password) {}
}

abstract readonly class NotBuilt
{
    public function __construct(public int $number) {}
}

final class TypedObjectTest extends TestCase
{
    private const string FULL = '{"count":2,"flags":[true],"main":{"size":2,"weight":1.5},"new":false,"numbers":[1,2],"parts":[{"size":1,"weight":2}],"size":1,"sizes":[2,1],"the-name":"abc","weights":[0.5,3],"words":["a",""]}';

    #[Test]
    public function aTypeGoesThereAndBack(): void
    {
        $type = TypedObject::of(Everything::class);

        $object = $type->read(self::object(self::FULL));

        self::assertEquals(new Everything(
            name: 'abc',
            count: 2,
            main: new Part(Size::Large, 1.5),
            parts: [new Part(Size::Small, 2.0)],
            sizes: [Size::Large, Size::Small],
            numbers: [1, 2],
            words: ['a', ''],
            flags: [true],
            weights: [0.5, 3.0],
            new: false,
            size: Size::Small,
        ), $object);
        self::assertSame([2.0, 3.0], [$object->parts[0]->weight, $object->weights[1]], 'an integer is the double that the type asks for');
        self::assertSame(self::FULL, CanonicalJson::of($type->write($object)));
    }

    #[Test]
    public function whatMayBeLeftOutHasTheValueOfTheClass(): void
    {
        self::assertEquals(
            new Everything(name: 'a', count: 1, main: null),
            TypedObject::of(Everything::class)->read(self::object('{"the-name":"a","count":1.0,"main":null}')),
        );
        self::assertEquals(
            new Everything(name: 'a', count: 1, main: null, words: ['b'], size: Size::Large),
            TypedObject::of(Everything::class)->read(self::object('{"size":2,"words":["b"],"the-name":"a","count":1,"main":null}')),
            'and a value after it stays in its place',
        );
        self::assertEquals(new Nothing(), TypedObject::of(Nothing::class)->read(new JsonObject()));
    }

    #[Test]
    #[TestWith(['9007199254740991'])]
    #[TestWith(['9007199254740991.0'])]
    #[TestWith(['-9007199254740991.0'])]
    #[TestWith(['9.007199254740991e15'])]
    public function aWholeNumberIsAnIntegerHoweverItIsWritten(string $number): void
    {
        $invoice = TypedObject::of(Invoice::class)->read(self::object('{"id":' . $number . ',"customer":"Bia","total":1}'));

        self::assertSame($number[0] === '-' ? -9_007_199_254_740_991 : 9_007_199_254_740_991, $invoice->id);
    }

    #[Test]
    public function theSchemaHasEveryObjectInItsPlaceAndClosed(): void
    {
        $part = '{"additionalProperties":false,"properties":{"size":{"enum":[1,2]},"weight":{"type":"number"}},"required":["size"],"type":"object"}';
        $schema = CanonicalJson::of(TypedObject::of(Everything::class)->schema);

        self::assertStringContainsString('"main":{"anyOf":[' . $part . ',{"type":"null"}]}', $schema);
        self::assertStringContainsString('"parts":{"items":' . $part . ',"type":"array"}', $schema);
        self::assertStringContainsString('"the-name":{"deprecated":true,"description":"As printed.","examples":["abc"],"maxLength":3,"minLength":1,"pattern":"^[a-z]*$","type":"string"}', $schema);
        self::assertStringContainsString('"count":{"maximum":9,"minimum":1,"type":"integer"}', $schema);
        self::assertStringContainsString('"required":["the-name","count","main"]', $schema);
        self::assertStringNotContainsString('$ref', $schema);
        self::assertSame(3, substr_count($schema, '"additionalProperties":false'));
        self::assertSame('{"additionalProperties":false,"type":"object"}', CanonicalJson::of(TypedObject::of(Nothing::class)->schema));
    }

    /**
     * @param class-string $class
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refused')]
    public function aTypeThatTheTwoSidesCannotBothExpressIsRefused(string $class, UnsupportedTypeException $rule): void
    {
        try {
            TypedObject::of($class);
            self::fail("{$class} is no type of a tool");
        } catch (UnsupportedTypeException $refused) {
            self::assertSame([$rule->getMessage(), $rule->type, $rule->keywords], [$refused->getMessage(), $refused->type, $refused->keywords]);
        }
    }

    /**
     * @return iterable<string, array{class-string, UnsupportedTypeException}>
     */
    public static function refused(): iterable
    {
        yield 'a date' => [WithADate::class, UnsupportedTypeException::uncheckedKeywords(WithADate::class . '::$at', ['type', 'format'])];
        yield 'a format' => [WithAFormat::class, UnsupportedTypeException::uncheckedKeywords(WithAFormat::class . '::$mail', ['format'])];
        yield 'a rule of a text on a list of texts' => [WithARuleOfItsItems::class, UnsupportedTypeException::uncheckedKeywords(WithARuleOfItsItems::class . '::$words', ['maxLength'])];
        yield 'a rule of a number on an enum' => [WithARuleOnAnEnum::class, UnsupportedTypeException::uncheckedKeywords(WithARuleOnAnEnum::class . '::$size', ['maximum'])];
        yield 'a list of anything' => [WithAnOpenList::class, UnsupportedTypeException::listWithoutItems(WithAnOpenList::class . '::$all')];
        yield 'two types' => [WithTwoTypes::class, UnsupportedTypeException::severalTypes(WithTwoTypes::class . '::$either')];
        yield 'anything' => [WithAnything::class, UnsupportedTypeException::unknownType(WithAnything::class . '::$anything')];
        yield 'itself' => [WithItself::class, UnsupportedTypeException::containingItself(WithItself::class)];
        yield 'itself inside another' => [WithAChildOfItself::class, UnsupportedTypeException::containingItself(WithAChildOfItself::class)];
        yield 'an enum that a double does not keep' => [WithAHugeEnum::class, UnsupportedTypeException::valuesOutOfReach(WithAHugeEnum::class . '::$huge')];
        yield 'a bound that a double does not keep' => [WithAHugeBound::class, UnsupportedTypeException::boundsOutOfReach(WithAHugeBound::class . '::$number')];
        yield 'a lower bound that a double does not keep' => [WithAHugeBoundBelow::class, UnsupportedTypeException::boundsOutOfReach(WithAHugeBoundBelow::class . '::$number')];
        yield 'a bound of an integer that is not one' => [WithABoundInHalves::class, UnsupportedTypeException::boundsOutOfReach(WithABoundInHalves::class . '::$number')];
        yield 'an upper bound of an integer that is not one' => [WithAnUpperBoundInHalves::class, UnsupportedTypeException::boundsOutOfReach(WithAnUpperBoundInHalves::class . '::$number')];
        yield 'a parameter that is not public' => [WithAPrivateParameter::class, UnsupportedTypeException::parameterWithoutProperty(WithAPrivateParameter::class . '::$b')];
        yield 'a parameter that is not a property' => [WithAPlainParameter::class, UnsupportedTypeException::parameterWithoutProperty(WithAPlainParameter::class . '::$number')];
        yield 'a property that the constructor does not take' => [WithAPropertyOfItsOwn::class, UnsupportedTypeException::propertyWithoutParameter(WithAPropertyOfItsOwn::class)];
        yield 'a property that the schema leaves out' => [WithASecret::class, UnsupportedTypeException::leftOutOfTheSchema(WithASecret::class . '::$password')];
        yield 'a class that nobody can build' => [NotBuilt::class, UnsupportedTypeException::notBuildable(NotBuilt::class)];
    }

    #[Test]
    public function theCauseSaysWhyThereIsNoSchema(): void
    {
        try {
            TypedObject::of(WithAPureEnum::class);
            self::fail('an enum without values has no schema');
        } catch (UnsupportedTypeException $refused) {
            self::assertSame(WithAPureEnum::class, $refused->type);
            self::assertInstanceOf(OpenApiException::class, $refused->getPrevious());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValueThatDoesNotFitIsRefusedByItsRule(): void
    {
        try {
            TypedObject::of(Part::class)->read(self::object('{"size":3}'));
            self::fail('3 is not a size');
        } catch (RefusedValueException $refused) {
            self::assertSame(['arguments.size', 'enum', 'arguments.size is not one of: 1, 2'], [$refused->violation->field, $refused->violation->code, $refused->violation->message]);
            self::assertSame('Invalid arguments: arguments.size is not one of: 1, 2.', $refused->clientMessage());
        }
    }

    #[Test]
    #[DataProvider('results')]
    public function aResultThatDoesNotFitDoesNotLeave(object $result, string $rule, string $keyword): void
    {
        try {
            TypedObject::of(Everything::class)->write($result);
            self::fail($rule);
        } catch (InvalidResultException $refused) {
            self::assertSame([$rule, $keyword], [$refused->violation?->message, $refused->violation?->code]);
        }
    }

    /**
     * @return iterable<string, array{object, string, string}>
     */
    public static function results(): iterable
    {
        $with = static fn(mixed ...$members): object => new ReflectionClass(Everything::class)->newInstance(...['name' => 'a', 'count' => 1, 'main' => null, ...$members]);

        yield 'another class' => [new Nothing(), 'result is not a ' . Everything::class, 'type'];
        yield 'a bound' => [$with(count: 10), 'result.count is more than 9', 'maximum'];
        yield 'an item of another type' => [$with(numbers: ['1']), 'result.numbers[] is not an integer', 'type'];
        yield 'an item of another class' => [$with(parts: [new Nothing()]), 'result.parts[] is not a ' . Part::class, 'type'];
        yield 'an item that is not an object' => [$with(parts: ['part']), 'result.parts[] is not a ' . Part::class, 'type'];
        yield 'an item of another enum' => [$with(sizes: [3]), 'result.sizes[] is not one of: 1, 2', 'enum'];
        yield 'a list with names' => [$with(words: ['a' => 'b']), 'result.words is not an array', 'type'];
        yield 'a property that a subclass adds' => [$with(main: new PartWithMore(Size::Small)), 'result.main has a public property that ' . Part::class . ' does not declare', 'additionalProperties'];
        yield 'not a number' => [$with(weights: [NAN]), 'result.weights[] is not a number', 'type'];
    }

    private static function object(string $json): JsonObject
    {
        $value = StrictJsonReader::read($json);

        return $value instanceof JsonObject ? $value : new JsonObject();
    }
}
