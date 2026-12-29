<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Mcp\Tests\Support\SourceTree;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionFunction;
use ReflectionParameter;
use ReflectionProperty;
use Throwable;

/** Specification §16, §18, §19.8, §29.2 and §30: how types, members, calls and tests are written. */
final class CodingRulesTest extends TestCase
{
    /** What reads, writes or watches a stream changes while it does, and Decisions while the rules decide. One process has one of each, or one for each call. */
    private const array WITH_STATE = [
        'Core\Codec\Call', 'Core\Codec\Frames', 'Core\Codec\Inbox', 'Core\Codec\Pulse', 'Core\Codec\StdioServer',
        'Core\Decisions',
        'Core\Supervision\ControlPipe', 'Core\Supervision\EpochBoundary', 'Core\Supervision\Flow', 'Core\Supervision\Line',
        'Core\Supervision\ProcessTree', 'Core\Supervision\Supervisor', 'Core\Supervision\Watch', 'Core\Wire',
    ];

    #[Test]
    public function everyClassIsFinalAndAValueIsImmutable(): void
    {
        $changing = [];

        foreach (SourceTree::types() as $name => $type) {
            if ($type->isInterface() || $type->isEnum()) {
                continue;
            }

            self::assertTrue($type->isFinal(), $name);
            $own = array_filter($type->getProperties(), static fn(ReflectionProperty $property): bool => $property->getDeclaringClass()->getName() === $type->getName());

            if (!$type->isReadOnly() && !($type->isSubclassOf(Throwable::class) && array_all($own, static fn(ReflectionProperty $property): bool => $property->isReadOnly()))) {
                $changing[] = $name;
            }
        }

        self::assertSame(self::WITH_STATE, $changing);
    }

    #[Test]
    public function aClassIsAtMostTwoLevelsDeep(): void
    {
        foreach (SourceTree::types() as $name => $type) {
            $parent = $type->getParentClass();

            self::assertTrue($parent === false || str_starts_with($parent->getName(), 'KaririCode\Exception\\'), $name);
        }
    }

    #[Test]
    public function aNameSaysWhatATypeIs(): void
    {
        foreach (array_keys(SourceTree::types()) as $name) {
            self::assertDoesNotMatchRegularExpression('/(Interface|Manager|Helper|Utils?|Factory|Abstract\w+)$/', $name);
        }
    }

    #[Test]
    public function aTypeHasNoAccessorsNoMagicAndDoesNotSerializeItself(): void
    {
        foreach (SourceTree::types() as $name => $type) {
            foreach (array_keys(SourceTree::methods($type)) as $method) {
                self::assertDoesNotMatchRegularExpression('/^(__(?!construct$)|[gs]et[A-Z]|(to|from)Array$|(to|from)Json$|jsonSerialize$|(un)?serialize$)/', $method, $name);
            }
        }
    }

    #[Test]
    public function aQuestionIsAnsweredWithYesOrNo(): void
    {
        $question = '/^(is|are|has|can|could|may|should|was|needs)[A-Z]/';

        foreach (SourceTree::types() as $name => $type) {
            foreach (SourceTree::methods($type) as $method) {
                if (preg_match($question, $method->getName()) === 1) {
                    self::assertSame('bool', (string) $method->getReturnType(), "{$name}::{$method->getName()}()");
                }
            }

            foreach ($type->getProperties() as $property) {
                if (preg_match($question, $property->getName()) === 1) {
                    self::assertSame('bool', (string) $property->getType(), "{$name}::\${$property->getName()}");
                }
            }
        }
    }

    /** One process serves call after call. */
    #[Test]
    public function nothingIsKeptInStaticState(): void
    {
        foreach (SourceTree::files('src') as $file => $code) {
            $kept = new NodeFinder()->find(
                self::statements($code),
                static fn(Node $node): bool => $node instanceof Node\Stmt\Static_ || $node instanceof Node\Stmt\Global_
                    || ($node instanceof Node\Stmt\Property && $node->isStatic()),
            );

            self::assertSame([], $kept, $file);
        }
    }

    #[Test]
    public function aCallWithThreeOrMoreArgumentsNamesThem(): void
    {
        $positional = [];

        foreach (SourceTree::files('src') as $file => $code) {
            foreach (new NodeFinder()->findInstanceOf(self::statements($code), Node\Expr\CallLike::class) as $call) {
                // The style of a function is the function's own (§30).
                if ($call instanceof Node\Expr\FuncCall || $call->isFirstClassCallable()) {
                    continue;
                }

                $arguments = array_filter($call->getArgs(), static fn(Node\Arg $argument): bool => !$argument->unpack);

                if (count($arguments) >= 3 && array_any($arguments, static fn(Node\Arg $argument): bool => $argument->name === null)) {
                    $positional[] = "{$file}:{$call->getStartLine()}";
                }
            }
        }

        self::assertSame([], $positional);
    }

    /**
     * The tracing JIT frees the wrong memory after a call that gives a reference by the name of its parameter, when the
     * function is known only at run time: a server ended with a segmentation fault within its first calls. PHP 8.4.29
     * repaired it (php-src GH-25359). With a leading backslash the compiler knows the function.
     */
    #[Test]
    public function aReferenceIsNotGivenByNameToAFunctionThatIsFoundAtRunTime(): void
    {
        $found = [];

        foreach (SourceTree::files('src') as $file => $code) {
            foreach (new NodeFinder()->findInstanceOf(self::statements($code), Node\Expr\FuncCall::class) as $call) {
                if (!$call->name instanceof Node\Name || $call->name->isFullyQualified() || $call->isFirstClassCallable()) {
                    continue;
                }

                $references = array_filter(new ReflectionFunction($call->name->toString())->getParameters(), static fn(ReflectionParameter $parameter): bool => $parameter->isPassedByReference());
                $names = array_map(static fn(ReflectionParameter $parameter): string => $parameter->getName(), $references);

                if (array_any($call->getArgs(), static fn(Node\Arg $argument): bool => in_array($argument->name?->toString(), $names, true))) {
                    $found[] = "{$file}:{$call->getStartLine()}";
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function aTestIsMarkedAndNamedByWhatItShows(): void
    {
        $tests = 0;

        foreach (array_keys(SourceTree::files('tests')) as $file) {
            if (!str_ends_with($file, 'Test.php')) {
                continue;
            }

            $class = 'KaririCode\Mcp\Tests\\' . strtr(substr($file, 0, -4), '/', '\\');
            self::assertTrue(class_exists($class), $class);

            foreach (SourceTree::methods(new ReflectionClass($class)) as $method) {
                if (!$method->isPublic() || $method->isStatic() || in_array($method->getName(), ['setUp', 'tearDown'], true)) {
                    continue;
                }

                self::assertNotSame([], $method->getAttributes(Test::class), "{$file}: {$method->getName()}");
                self::assertStringStartsNotWith('test', $method->getName(), $file);
                ++$tests;
            }
        }

        self::assertGreaterThan(200, $tests, 'the tests were found');
    }

    /**
     * @return list<Node\Stmt>
     */
    private static function statements(string $code): array
    {
        return array_values(new ParserFactory()->createForHostVersion()->parse($code) ?? []);
    }
}
