<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core;

use Closure;
use KaririCode\Mcp\Core\Shape;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * One row for each rule and each side of it. That a schema and its rule accept
 * the same values is the matter of the differential test (proof/m1).
 */
final class ShapeTest extends TestCase
{
    /**
     * @param Closure(): Shape               $make
     * @param array<array-key, string|null> $verdicts the first broken rule of each value in JSON, or null
     */
    #[Test]
    #[DataProvider('shapes')]
    public function aShapeIsASchemaAndTheRuleThatRuns(Closure $make, string $schema, array $verdicts): void
    {
        $shape = $make();

        self::assertSame($schema, CanonicalJson::of($shape->schema));

        foreach ($verdicts as $json => $broken) {
            self::assertSame($broken, $shape->broken(StrictJsonReader::read((string) $json), 'in')?->message, (string) $json);
        }
    }

    /**
     * @return iterable<string, array{Closure(): Shape, string, array<array-key, string|null>}>
     */
    public static function shapes(): iterable
    {
        yield 'any text' => [static fn(): Shape => Shape::text(), '{"type":"string"}', ['""' => null, '"a"' => null, '1' => 'in is not a string', 'null' => 'in is not a string', '[]' => 'in is not a string']];
        yield 'a length in characters' => [static fn(): Shape => Shape::text(1, 2), '{"maxLength":2,"minLength":1,"type":"string"}', ['""' => 'in has less than 1 characters', '"é"' => null, '"👍👍"' => null, '"abc"' => 'in has more than 2 characters', '"👍👍👍"' => 'in has more than 2 characters']];
        yield 'a pattern' => [static fn(): Shape => Shape::text(pattern: '^[a-z~]+$'), '{"pattern":"^[a-z~]+$","type":"string"}', ['"a~"' => null, '"a\n"' => 'in does not match ^[a-z~]+$', '"A"' => 'in does not match ^[a-z~]+$']];
        yield 'any integer' => [static fn(): Shape => Shape::integer(), '{"maximum":9007199254740991,"minimum":-9007199254740991,"type":"integer"}', [
            '1' => null, '1.0' => null, '1e2' => null, '-0' => null, '9007199254740991' => null, '-9007199254740991' => null,
            '9007199254740992' => 'in is more than 9007199254740991', '-9007199254740992' => 'in is less than -9007199254740991', '1e300' => 'in is more than 9007199254740991',
            '1.5' => 'in is not an integer', '"1"' => 'in is not an integer', 'true' => 'in is not an integer', 'null' => 'in is not an integer',
        ]];
        yield 'an integer in a range' => [static fn(): Shape => Shape::integer(0, 3), '{"maximum":3,"minimum":0,"type":"integer"}', ['0' => null, '3' => null, '-1' => 'in is less than 0', '4' => 'in is more than 3']];
        yield 'any number' => [static fn(): Shape => Shape::number(), '{"type":"number"}', ['1' => null, '1.5' => null, '1e300' => null, '9007199254740993' => null, '"1"' => 'in is not a number', 'false' => 'in is not a number']];
        yield 'a number in a range' => [static fn(): Shape => Shape::number(0.5, 1.5), '{"maximum":1.5,"minimum":0.5,"type":"number"}', ['0.5' => null, '1.5' => null, '0.4' => 'in is less than 0.5', '2' => 'in is more than 1.5']];
        yield 'a number under a bound that is no longer exact' => [static fn(): Shape => Shape::number(most: 1_000_000_000_000_000_000), '{"maximum":1000000000000000000,"type":"number"}', [
            '1000000000000000000' => null, '1e18' => null, '1000000000000000001' => null, '1000000000000000128' => 'in is more than 1000000000000000000',
        ]];
        yield 'true or false' => [static fn(): Shape => Shape::flag(), '{"type":"boolean"}', ['true' => null, 'false' => null, '0' => 'in is not true or false', '"true"' => 'in is not true or false']];
        yield 'an id' => [static fn(): Shape => Shape::id(), '{"type":["string","integer"]}', ['1' => null, '"1"' => null, '1.0' => 'in is not a string or a 64-bit integer in plain digits']];
        yield 'one of some texts' => [static fn(): Shape => Shape::oneOf(['a', 'b']), '{"enum":["a","b"]}', ['"a"' => null, '"c"' => 'in is not one of: a, b', 'null' => 'in is not one of: a, b']];
        yield 'one of some integers' => [static fn(): Shape => Shape::oneOf([0, 2]), '{"enum":[0,2]}', ['0' => null, '2.0' => null, '2.5' => 'in is not one of: 0, 2', '1e300' => 'in is not one of: 0, 2', '"2"' => 'in is not one of: 0, 2', 'false' => 'in is not one of: 0, 2']];
        yield 'a list' => [static fn(): Shape => Shape::listOf(Shape::flag()), '{"items":{"type":"boolean"},"type":"array"}', ['[]' => null, '[true,false]' => null, '[true,1]' => 'in[] is not true or false', '{}' => 'in is not an array']];
        yield 'a closed object' => [static fn(): Shape => Shape::closed(['a' => Shape::integer(), 'b' => Shape::flag()], ['a']), '{"additionalProperties":false,"properties":{"a":{"maximum":9007199254740991,"minimum":-9007199254740991,"type":"integer"},"b":{"type":"boolean"}},"required":["a"],"type":"object"}', [
            '{"a":1}' => null, '{"b":true,"a":1}' => null, '{}' => 'in has no a', '{"a":1,"c":1}' => 'in has a name that is not declared; it takes: a, b', '{"a":"1"}' => 'in.a is not an integer', '[]' => 'in is not an object', '{"a":1,"0":2}' => 'in has a name that is not declared; it takes: a, b',
        ]];
        yield 'a closed object without members' => [static fn(): Shape => Shape::closed(), '{"additionalProperties":false,"type":"object"}', ['{}' => null, '{"a":1}' => 'in has a name that is not declared; it takes none']];
        yield 'an open object' => [static fn(): Shape => Shape::object(['a' => Shape::flag()]), '{"properties":{"a":{"type":"boolean"}},"type":"object"}', ['{"b":1}' => null, '{"a":1}' => 'in.a is not true or false']];
        yield 'an object of one kind of members' => [static fn(): Shape => Shape::object(others: Shape::flag()), '{"additionalProperties":{"type":"boolean"},"type":"object"}', ['{"any":true}' => null, '{"any":1}' => 'in.* is not true or false']];
        yield 'something or null' => [static fn(): Shape => Shape::flag()->orNull(), '{"anyOf":[{"type":"boolean"},{"type":"null"}]}', ['null' => null, 'true' => null, '1' => 'in is not true or false']];
        yield 'what is said about it' => [static fn(): Shape => Shape::flag()->described(['description' => 'Paid?']), '{"description":"Paid?","type":"boolean"}', ['true' => null, '1' => 'in is not true or false']];
    }

    /** The field and the code are for a program, and the message says both to a person. */
    #[Test]
    #[TestWith(['{"text":1}', 'in.text', 'type'])]
    #[TestWith(['{"text":""}', 'in.text', 'minLength'])]
    #[TestWith(['{"text":"abcd"}', 'in.text', 'maxLength'])]
    #[TestWith(['{"text":"A"}', 'in.text', 'pattern'])]
    #[TestWith(['{"count":0}', 'in.count', 'minimum'])]
    #[TestWith(['{"count":10}', 'in.count', 'maximum'])]
    #[TestWith(['{"text":"a","sizes":[1,3]}', 'in.sizes[]', 'enum'])]
    #[TestWith(['{}', 'in', 'required'])]
    #[TestWith(['{"text":"a","more":1}', 'in', 'additionalProperties'])]
    public function aBrokenRuleNamesTheMemberAndTheKeyword(string $json, string $field, string $keyword): void
    {
        $shape = Shape::closed(
            ['text' => Shape::text(1, 3, '^[a-z]*$'), 'count' => Shape::integer(1, 9), 'sizes' => Shape::listOf(Shape::oneOf([1, 2]))],
            required: $json === '{}' ? ['text'] : [],
        );
        $broken = $shape->broken(StrictJsonReader::read($json), 'in');

        self::assertSame([$field, $keyword], [$broken?->field, $broken?->code]);
        self::assertStringStartsWith("{$field} ", $broken->message ?? '');
    }

    #[Test]
    #[TestWith(['^[a-z]+(?:-[a-z]+)*$'])]
    #[TestWith(['^\\$[0-9]{1,3}(?:\\.[0-9]{2})?$'])]
    #[TestWith(['[^\\]\\-]'])]
    #[TestWith(['[^^]'])]
    #[TestWith(['a|b|'])]
    #[TestWith(['(ab)+?c{2,}'])]
    #[TestWith([''])]
    public function aPatternThatEveryReaderUnderstandsAlikeIsTaken(string $pattern): void
    {
        self::assertSame($pattern, Shape::text(pattern: $pattern)->schema->members['pattern'] ?? null);
    }

    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['\\d+'])]
    #[TestWith(['\\w'])]
    #[TestWith(['\\bword'])]
    #[TestWith(['a.b'])]
    #[TestWith(['(?i)abc'])]
    #[TestWith(['(?=a)a'])]
    #[TestWith(['(a)\\1'])]
    #[TestWith(['a++'])]
    #[TestWith(['a*+'])]
    #[TestWith(['[[:alpha:]]'])]
    #[TestWith(['a{'])]
    #[TestWith(['a{,2}'])]
    #[TestWith([']'])]
    #[TestWith(['(a'])]
    #[TestWith(['[z-a]'])]
    #[TestWith(['[^]'])]
    #[TestWith(['^[^][a]$'])]
    #[TestWith(['\\-'])]
    #[TestWith(['(*UTF8)a'])]
    #[TestWith(["a\xE9"])]
    public function aPatternThatTwoReadersCouldUnderstandInTwoWaysIsRefused(string $pattern): void
    {
        try {
            Shape::text(pattern: $pattern);
            self::fail('two readers could understand it in two ways');
        } catch (UnsupportedTypeException $refused) {
            self::assertSame($pattern, $refused->type);
            self::assertStringContainsString('the same in PCRE and in ECMA-262', $refused->getMessage());
        }
    }

    /**
     * The JIT of PCRE has a small stack, and a group that repeats uses it for
     * each repetition. What does not fit there is matched without it.
     */
    #[Test]
    #[TestWith(['^(?:a|b)+$', 'ab', 10_000])]
    #[TestWith(['^(?:(?:(?:(?:a|b)|c)|d)|e)+$', 'a', 10_000])]
    #[TestWith(['^[a-z]+(?:-[a-z]+)*$', 'a-aa', 10_000])]
    #[TestWith(['^[a-z]+$', 'ab', 1_000_000])]
    public function aLongTextIsReadLikeAShortOne(string $pattern, string $part, int $characters): void
    {
        $text = str_repeat($part, intdiv($characters, strlen($part)));
        $shape = Shape::text(pattern: $pattern);

        self::assertNull($shape->broken($text, 'in'));
        self::assertSame("in does not match {$pattern}", $shape->broken(substr($text, 1) . '!', 'in')?->message);
    }

    #[Test]
    public function theFallbackPatternStaysAnchored(): void
    {
        $pattern = '^(?:(?:(?:(?:a|b)|c)|d)|e)+$';
        $shape = Shape::text(pattern: $pattern);
        $text = str_repeat('a', 4_000) . '!' . str_repeat('a', 5_999);

        self::assertSame("in does not match {$pattern}", $shape->broken($text, 'in')?->message);
    }

    /**
     * PCRE keeps something for each repetition of a group, and gives up on a
     * text that is too long for that. So the schema says how long it can be.
     */
    #[Test]
    #[TestWith(['^(?:a|b)+$'])]
    #[TestWith(['^(?:a|b)*$'])]
    #[TestWith(['^(?:a|b){2,}$'])]
    #[TestWith(['^(?:[\\]a|b])+$'])]
    public function aGroupThatRepeatsLimitsItsText(string $pattern): void
    {
        $shape = Shape::text(pattern: $pattern);

        self::assertSame(10_000, $shape->schema->members['maxLength'] ?? null);
        self::assertNull($shape->broken(str_repeat('a', 10_000), 'in'));
        self::assertSame('in has more than 10000 characters', $shape->broken(str_repeat('a', 10_001), 'in')?->message);
        self::assertSame(20, Shape::text(most: 20, pattern: $pattern)->schema->members['maxLength'] ?? null, 'and a type can say less');

        try {
            Shape::text(most: 10_001, pattern: $pattern);
            self::fail('PCRE could give up on such a text');
        } catch (UnsupportedTypeException $refused) {
            self::assertSame($pattern, $refused->type);
            self::assertStringContainsString('at most 10000 characters', $refused->getMessage());
        }
    }

    #[Test]
    #[TestWith(['^(?:ab)?c+$'])]
    #[TestWith(['^(?:a|b){3}$'])]
    #[TestWith(['^\\(a\\)+$'])]
    public function anyOtherPatternDoesNot(string $pattern): void
    {
        self::assertArrayNotHasKey('maxLength', Shape::text(pattern: $pattern)->schema->members);
    }

    /** The refusal does not say that the text is wrong: PCRE stopped looking, or could not begin. */
    #[Test]
    public function aTextThatCannotBeCheckedIsRefusedAsThat(): void
    {
        $shape = Shape::text(pattern: '^(?:a+)+$');

        self::assertSame('in cannot be checked against ^(?:a+)+$', $shape->broken(str_repeat('a', 40) . '!', 'in')?->message);
        self::assertSame('in cannot be checked against ^(?:a+)+$', $shape->broken("a\xE9", 'in')?->message, 'nor can what is not UTF-8');
    }

    #[Test]
    public function aNumberThatIsNotOneDoesNotFit(): void
    {
        self::assertSame('x is not a number', Shape::number()->broken(NAN, 'x')?->message);
        self::assertSame('x is not a number', Shape::number()->broken(INF, 'x')?->message);
        self::assertSame('x is not an array', Shape::listOf(Shape::flag())->broken(['a' => true], 'x')?->message);
    }
}
