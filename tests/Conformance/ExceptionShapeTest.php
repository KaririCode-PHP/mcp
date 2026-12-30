<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Contract\Result\ValidationError;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Mcp\Core\Shape;
use KaririCode\Mcp\Exception\McpCode;
use KaririCode\Mcp\Tests\Support\SourceTree;
use KaririCode\Mcp\ValueObject\Recorded;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use RuntimeException;
use Throwable;

/** Specification §8.4: one class and one code for each failure, a fixed sentence for each rule, and data in properties. */
final class ExceptionShapeTest extends TestCase
{
    #[Test]
    public function aFailureIsBuiltByItsNamedConstructorsOnly(): void
    {
        foreach (self::failures() as $name => $type) {
            self::assertTrue($type->isFinal(), $name);
            self::assertTrue($type->getConstructor()?->isPrivate(), $name);
            self::assertNotSame([], self::rules($type), $name);
        }

        self::assertCount(count(McpCode::cases()), self::failures());
    }

    #[Test]
    public function aFailureHasOneCodeAndNoOtherFailureHasIt(): void
    {
        $codes = [];

        foreach (self::failures() as $name => $type) {
            $own = array_unique(array_map(static fn(ReflectionMethod $rule): mixed => self::build($rule, 1)->getCode(), self::rules($type)));
            self::assertCount(1, $own, $name);
            $codes = [...$codes, ...$own];
        }

        sort($codes);
        self::assertSame(array_map(static fn(McpCode $code): int => $code->value, McpCode::cases()), $codes);
    }

    /** A rule states itself. What varies is data, so no name and no text of a person gets into a log with it. */
    #[Test]
    public function theSentenceOfARuleDoesNotVary(): void
    {
        foreach (self::failures() as $name => $type) {
            foreach (self::rules($type) as $rule) {
                $message = self::build($rule, 1)->getMessage();

                self::assertSame($message, self::build($rule, 2)->getMessage(), "{$name}::{$rule->getName()}()");
                self::assertMatchesRegularExpression('/\A\[MCP_56\d\d\] [A-Zk].+\.\z/u', $message, "{$name}::{$rule->getName()}()");
            }
        }
    }

    #[Test]
    public function noTwoRulesHaveTheSameSentence(): void
    {
        $sentences = [];

        foreach (self::failures() as $type) {
            array_push($sentences, ...array_map(static fn(ReflectionMethod $rule): string => self::build($rule, 1)->getMessage(), self::rules($type)));
        }

        self::assertSame(array_unique($sentences), $sentences);
    }

    #[Test]
    public function aFailureNamesThePlaceThatThrewIt(): void
    {
        foreach (self::failures() as $name => $type) {
            foreach (self::rules($type) as $rule) {
                $data = self::data($rule, 1);
                [$failure, $line] = [$rule->getClosure()(...$data), __LINE__];

                self::assertInstanceOf(Throwable::class, $failure);
                self::assertSame([__FILE__, $line], [$failure->getFile(), $failure->getLine()], "{$name}::{$rule->getName()}()");
            }
        }
    }

    #[Test]
    public function nothingElseBuildsAFailure(): void
    {
        foreach (array_diff_key(SourceTree::types(), self::failures()) as $name => $type) {
            foreach (SourceTree::methods($type) as $method) {
                self::assertDoesNotMatchRegularExpression('/(Exception|Throwable|Error)(\||$)/', (string) $method->getReturnType(), "{$name}::{$method->getName()}()");
            }
        }
    }

    #[Test]
    public function theCodesAreInTheBlockThatTheRegistryGivesThisPackage(): void
    {
        $table = new ErrorCodeTable(McpCode::class);
        $rows = array_values(array_filter(
            explode("\n", SourceTree::read('vendor/kariricode/exception/CODE-BLOCKS.md')),
            static fn(string $line): bool => str_contains($line, '| kariricode/mcp |'),
        ));

        self::assertCount(1, $rows);
        self::assertStringStartsWith("| {$table->block->first}–{$table->block->last} | {$table->prefix} | kariricode/mcp |", $rows[0]);
    }

    /**
     * @return array<string, ReflectionClass<Throwable>>
     */
    private static function failures(): array
    {
        return array_filter(SourceTree::types(), static fn(ReflectionClass $type): bool => !$type->isInterface() && $type->isSubclassOf(Throwable::class));
    }

    /**
     * @param ReflectionClass<Throwable> $type
     *
     * @return list<ReflectionMethod> its named constructors
     */
    private static function rules(ReflectionClass $type): array
    {
        return array_values(array_filter(SourceTree::methods($type), static fn(ReflectionMethod $method): bool => $method->isStatic() && $method->isPublic()));
    }

    private static function build(ReflectionMethod $rule, int $sample): Throwable
    {
        $failure = $rule->invoke(null, ...self::data($rule, $sample));
        self::assertInstanceOf(Throwable::class, $failure);

        return $failure;
    }

    /**
     * @return list<mixed> one of the two samples for each parameter of a rule
     */
    private static function data(ReflectionMethod $rule, int $sample): array
    {
        return array_map(static fn(ReflectionParameter $parameter): mixed => match ((string) $parameter->getType()) {
            'string' => "text {$sample}",
            'int' => $sample,
            'array' => ["text {$sample}"],
            Throwable::class => new RuntimeException("cause {$sample}"),
            ValidationError::class => Shape::integer(least: 3)->broken($sample, 'result'),
            Recorded::class => $sample === 1 ? Recorded::late() : Recorded::cancelled(),
            default => throw new LogicException("no sample for \${$parameter->getName()}"),
        }, $rule->getParameters());
    }
}
