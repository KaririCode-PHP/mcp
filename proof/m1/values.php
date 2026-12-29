<?php

declare(strict_types=1);

// Makes types of tools at random, and values for the schema of each. For each
// value it writes one line of JSON: the type, the value, and whether
// TypedObject reads it. What TypedObject writes back has a line too, which the
// schema has to accept. Each pattern gets long texts too, which PCRE matches in
// another way than the short ones. judge.mjs reads the lines.
//
//     php values.php [types] [values of each] [seed]

namespace KaririCode\Mcp\Proof\Values;

use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;

require __DIR__ . '/../../vendor/autoload.php';

// The oracle's stdout is JSON lines only, including when an injected defect
// produces a PHP diagnostic (for example fractional-to-integer coercion).
ini_set('display_errors', 'stderr');

enum Currency: string
{
    case Real = 'BRL';
    case Euro = 'EUR';
    case Accent = 'é';
}

enum Level: int
{
    case Low = 0;
    case High = 10;
    case Below = -1;
}

final readonly class Nothing {}

/** Texts that say something about the counting of characters, or about patterns. */
const TEXTS = ['', 'a', 'ab', 'abc', 'ABC', 'a b', "a\n", "\n", 'é', 'éé', '👍', '👍👍', 'e\u{301}', 'a-b', 'a.b', 'a_b', '1', '12', '-1', '1.0', 'true', 'null', 'BRL', 'brl', "\u{2028}", ' ', "\u{A0}", "a\u{0}b"];
/** Patterns that Shape takes. */
const PATTERNS = ['^[a-z]+$', '^[A-Z]{3}$', '[0-9]', '^(?:a|b)+$', '^[^a]*$', '^a?b*c+$', '^[a-z]+(?:-[a-z]+)*$', '[é👍]', '^$|^a$', '\.', '^[\-a-z ]{1,2}$'];
/** What a long text repeats, and how many characters it has: the most under a group that repeats, where the JIT of PCRE runs out of stack, and more. */
const PARTS = ['a', 'ab', 'abc', 'a-a', 'A', '1', 'é'];
const LENGTHS = [10_000, 10_001, 45_000];
/** Values that fit few places, as JSON. */
const WILD = ['null', 'true', 'false', '0', '-0', '0.0', '-0.0', '1', '1.0', '1e0', '10e-1', '1.5', '-1', '-1.0', '10', '10.0', '1e2', '100E-1', '0.1', '1e300', '-1e300', '5e-324',
    '9007199254740991', '9007199254740992', '9007199254740993', '-9007199254740991', '-9007199254740992', '9223372036854775807', '-9223372036854775808', '9.007199254740991e15', '9.007199254740992e15', '1000000000000000001', '1000000000000000128',
    '""', '"1"', '"1.0"', '"true"', '"null"', '"BRL"', '[]', '{}', '[[]]', '[{}]', '[null]', '{"a":1}', '{"0":0}', '{"":""}', '[0,1]', '[1,"1"]'];
/** Names that no type here declares, and that a reader could take for something else. */
const NAMES = ['x', '', '0', '1', '-1', '__proto__', 'constructor', 'toString', 'P0', 'p0 ', "p0\u{0}", 'é'];

[$types, $values, $seed] = [(int) ($argv[1] ?? 200), (int) ($argv[2] ?? 200), (int) ($argv[3] ?? random_int(1, 1_000_000))];
mt_srand($seed);
fwrite(STDERR, "seed {$seed}\n");

/** @param list<mixed> $choices */
function one(array $choices): mixed
{
    return $choices[mt_rand(0, count($choices) - 1)];
}

function chance(int $percent): bool
{
    return mt_rand(1, 100) <= $percent;
}

function text(string $text): string
{
    return json_encode($text, JSON_THROW_ON_ERROR | (chance(50) ? 0 : JSON_UNESCAPED_UNICODE));
}

/**
 * The type and the rules of a property, as PHP code.
 *
 * @param list<class-string> $classes the classes that it can name
 *
 * @return array{string, array<string, string>}
 */
function property(array $classes): array
{
    $low = mt_rand(-3, 3);

    return match (mt_rand(0, 7)) {
        0, 1 => ['string', chance(60) ? ['minLength' => (string) max(0, $low), 'maxLength' => (string) (max(0, $low) + mt_rand(0, 3))] : (chance(60) ? ['pattern' => var_export(one(PATTERNS), true)] : [])],
        2 => ['int', chance(60) ? ['minimum' => (string) $low, 'maximum' => (string) ($low + mt_rand(0, 12))] : (chance(30) ? ['minimum' => '-9007199254740991'] : [])],
        3 => ['float', chance(60) ? ['minimum' => $low . one(['', '.5', '.0']), 'maximum' => (string) ($low + mt_rand(1, 12))] : (chance(40) ? ['maximum' => '1000000000000000000'] : [])],
        4 => ['bool', []],
        5 => [one([Currency::class, Level::class]), []],
        6 => [one($classes), []],
        default => ['array', ['items' => one(['\\' . one($classes) . '::class', '\\' . Currency::class . '::class', '\\' . Level::class . '::class', '\KaririCode\OpenApi\Enum\ScalarType::' . one(['String', 'Integer', 'Number', 'Boolean'])])]],
    };
}

/**
 * Declares a class whose constructor takes a few properties.
 *
 * @param list<class-string> $classes
 *
 * @return class-string
 */
function declareType(int $number, array $classes): string
{
    [$required, $optional] = [[], []];

    for ($index = mt_rand(0, 5); $index >= 0; --$index) {
        [$type, $rules] = property($classes);
        $rules = [...$rules, ...(chance(20) ? ['name' => var_export(one(['the-', 'the ', '$', 'é']) . $index, true)] : []), ...(chance(20) ? ['description' => "'Text.'"] : [])];
        $written = implode(', ', array_map(static fn(string $rule, string $value): string => "{$rule}: {$value}", array_keys($rules), $rules));
        $nullable = chance(30);
        $code = ($rules === [] ? '' : "#[\\KaririCode\\OpenApi\\Attribute\\Property({$written})] ") . 'public ' . ($nullable ? '?' : '') . (str_contains($type, '\\') ? '\\' . $type : $type) . " \$p{$index}";

        if ($nullable && chance(60)) {
            $optional[] = "{$code} = null";
        } elseif ($type === 'array' && chance(50)) {
            $optional[] = "{$code} = []";
        } else {
            $required[] = $code;
        }
    }

    eval('namespace KaririCode\Mcp\Proof\Values; final readonly class Type' . $number . ' { public function __construct(' . implode(', ', [...$required, ...$optional]) . ') {} }');

    return __NAMESPACE__ . '\Type' . $number;
}

/** A value for the schema, as JSON: most of the time one that fits. */
function value(JsonObject $schema, int $wild): string
{
    if (chance($wild)) {
        return one(WILD);
    }

    $rules = $schema->members;

    return match (true) {
        isset($rules['anyOf']) => value(one($rules['anyOf']), $wild),
        isset($rules['enum']) => written(one($rules['enum'])),
        $rules['type'] === 'string' => word($rules),
        $rules['type'] === 'integer' => number(one([$rules['minimum'], $rules['maximum'], $rules['minimum'] + 1, $rules['maximum'] - 1, 1, 0])),
        $rules['type'] === 'number' => number(one([$rules['minimum'] ?? -2.5, $rules['maximum'] ?? 7.25, ($rules['minimum'] ?? 0) + 0.5, 0.1, 1_000_000_000_000_000_001])),
        $rules['type'] === 'boolean' => one(['true', 'false']),
        $rules['type'] === 'null' => 'null',
        $rules['type'] === 'array' => '[' . implode(',', array_map(static fn(): string => value($rules['items'], $wild), array_fill(0, mt_rand(0, 3), 0))) . ']',
        default => members($rules, $wild),
    };
}

function written(int|string $value): string
{
    return is_int($value) ? number($value) : text($value);
}

/** The same number, written in one of the ways that JSON has. */
function number(int|float $value): string
{
    $plain = json_encode($value, JSON_THROW_ON_ERROR);

    return is_int($value) && abs($value) < 1_000_000 ? one([$plain, "{$plain}.0", "{$plain}e0", "{$plain}0e-1", "{$plain}.000E+0"]) : $plain;
}

/** @param array<string, mixed> $rules */
function word(array $rules): string
{
    $least = $rules['minLength'] ?? 0;
    $length = max(0, one([$least, $rules['maxLength'] ?? $least + 2, $least + 1, $least - 1, ($rules['maxLength'] ?? 2) + 1]));

    return text(isset($rules['pattern']) || chance(20) ? one(TEXTS) : str_repeat(one(['a', 'é', '👍', ' ']), $length));
}

/** @param array<string, mixed> $rules */
function members(array $rules, int $wild): string
{
    $written = [];

    foreach (($rules['properties'] ?? new JsonObject())->members as $name => $schema) {
        if (in_array($name, $rules['required'] ?? [], true) ? !chance(3) : chance(60)) {
            $written[] = text((string) $name) . ':' . value($schema, $wild);
        }
    }

    if (chance(4)) {
        $written[] = text(one(NAMES)) . ':' . one(WILD);
    }

    shuffle($written);

    return '{' . implode(',', $written) . '}';
}

function say(mixed ...$line): void
{
    echo json_encode($line, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
}

/** A line for the value, and one for what the type writes back when it took it. */
function compare(int $number, TypedObject $type, string $json): void
{
    try {
        $read = StrictJsonReader::read($json);
    } catch (MalformedPayloadException) {
        return; // Two readers could understand it in two ways, so it never gets to a schema.
    }

    try {
        $object = $read instanceof JsonObject ? $type->read($read) : null;
        say(type: $number, value: $json, accepted: $object !== null);
    } catch (RefusedValueException $refused) {
        $object = null;
        say(type: $number, value: $json, accepted: false, rule: $refused->violation->message);
    }

    if ($object !== null) {
        say(type: $number, value: CanonicalJson::of($type->write($object)), accepted: true, rule: 'written back');
    }
}

$classes = [Nothing::class];

for ($number = 0; $number < $types; ++$number) {
    $class = declareType($number, array_slice($classes, -6));
    $type = TypedObject::of($class);
    $schema = CanonicalJson::of($type->schema);

    // A schema grows with each class inside another one. Those that are large are not put inside a third.
    if (strlen($schema) < 6_000) {
        $classes[] = $class;
    }

    say(type: $number, schema: $schema);

    for ($count = 0; $count < $values; ++$count) {
        compare($number, $type, value($type->schema, one([0, 2, 10])));
    }
}

foreach (PATTERNS as $index => $pattern) {
    eval('namespace KaririCode\Mcp\Proof\Values; final readonly class Long' . $index . ' { public function __construct(#[\KaririCode\OpenApi\Attribute\Property(pattern: ' . var_export($pattern, true) . ')] public string $text) {} }');
    $type = TypedObject::of(__NAMESPACE__ . '\Long' . $index);
    say(type: $types + $index, schema: CanonicalJson::of($type->schema));

    foreach (PARTS as $part) {
        foreach (LENGTHS as $length) {
            compare($types + $index, $type, '{"text":' . text(str_repeat($part, intdiv($length, mb_strlen($part)))) . '}');
        }
    }
}

// A fixed integer type distinguishes non-integral numbers from integral JSON
// representations independently of the random property combinations.
final readonly class IntegerControl
{
    public function __construct(public int $quantity) {}
}

$number = $types + count(PATTERNS);
$type = TypedObject::of(IntegerControl::class);
say(type: $number, schema: CanonicalJson::of($type->schema));

foreach (['0', '1', '1.0', '1e0', '1.5', '-0.5', '0.1', '"1"', 'null'] as $value) {
    compare(number: $number, type: $type, json: '{"quantity":' . $value . '}');
}
