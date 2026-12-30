<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Mcp\Tests\Support\SourceTree;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;

/**
 * ADR-007: what a version promises for each type, and that no public signature
 * names a type without a promise. After the test of kariricode/parser.
 */
final class ApiSurfaceTest extends TestCase
{
    #[Test]
    public function everyTypeHasOneTier(): void
    {
        $tiers = array_map(self::tier(...), SourceTree::types());

        self::assertSame([], array_keys($tiers, '', true));
        self::assertGreaterThan(60, count($tiers), 'the types were found');
    }

    /** A change here is a change of the decision, and not a detail of a refactoring. */
    #[Test]
    public function onlyTheAuthorityIsStable(): void
    {
        self::assertSame(['Contract\Authority'], self::with('api'));
    }

    #[Test]
    public function theTypesBehindTheCommandOfTheSupervisorAreInternal(): void
    {
        $behind = array_filter(array_keys(SourceTree::types()), static fn(string $name): bool => str_contains($name, 'Supervis'));

        self::assertCount(13, $behind);
        self::assertSame([], array_values(array_diff($behind, self::with('internal'))));
    }

    #[Test]
    public function aPublicSignatureNamesNoInternalType(): void
    {
        self::assertSame([], [...self::exposures('api', ['internal', '']), ...self::exposures('experimental', ['internal', ''])]);
    }

    #[Test]
    public function aStableSignatureNamesOnlyStableTypes(): void
    {
        self::assertSame([], self::exposures('api', ['experimental', 'internal', '']));
    }

    /**
     * @param list<string> $refused
     *
     * @return list<string> each place where a type of this tier names a type of KaririCode that has one of the refused tiers
     */
    private static function exposures(string $tier, array $refused): array
    {
        $found = [];

        foreach (self::with($tier) as $name) {
            foreach (self::named(SourceTree::types()[$name]) as $place => $type) {
                if (in_array(self::tier(new ReflectionClass($type)), $refused, true)) {
                    $found[] = "{$name}{$place}: {$type}";
                }
            }
        }

        return $found;
    }

    /**
     * @return list<string> the names of the types of this tier, in their order and without the namespace of the package
     */
    private static function with(string $tier): array
    {
        return array_keys(array_map(self::tier(...), SourceTree::types()), $tier, true);
    }

    /**
     * @param ReflectionClass<object> $type
     *
     * @return string the one tier in its docblock, or an empty text when it has none or two
     */
    private static function tier(ReflectionClass $type): string
    {
        return preg_match_all('/^ \* @(api|experimental|internal)\b/m', (string) $type->getDocComment(), $tags) === 1 ? $tags[1][0] : '';
    }

    /**
     * @param ReflectionClass<object> $type
     *
     * @return iterable<string, class-string> the types of KaririCode in what this one declares for others, by their place
     */
    private static function named(ReflectionClass $type): iterable
    {
        foreach ($type->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $place = "::{$method->getName()}()";
            yield from self::classes($place, $method->getReturnType());

            foreach ($method->getParameters() as $parameter) {
                yield from self::classes("{$place} \${$parameter->getName()}", $parameter->getType());
            }
        }

        foreach ($type->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            yield from self::classes("::\${$property->getName()}", $property->getType());
        }

        foreach ([...$type->getInterfaceNames(), ...($type->getParentClass() === false ? [] : [$type->getParentClass()->getName()])] as $above) {
            if (str_starts_with($above, 'KaririCode\\')) {
                yield " is a {$above}" => $above;
            }
        }
    }

    /**
     * @return iterable<string, class-string>
     */
    private static function classes(string $place, ?ReflectionType $type): iterable
    {
        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            foreach ($type->getTypes() as $number => $one) {
                yield from self::classes("{$place} #{$number}", $one);
            }
        }

        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if (str_starts_with($name, 'KaririCode\\') && (class_exists($name) || interface_exists($name))) {
            yield $place => $name;
        }
    }
}
