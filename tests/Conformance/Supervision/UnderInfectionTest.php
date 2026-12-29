<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use KaririCode\Mcp\Core\Supervision\Supervisor;
use KaririCode\Mcp\Tests\Support\EndsProcesses;
use KaririCode\Mcp\Tests\Support\Program;
use KaririCode\Mcp\Tests\Support\SourceTree;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** A mutant of ProcessTree can take every process of its user for a part of the server, and kill() ends them. */
final class UnderInfectionTest extends TestCase
{
    use EndsProcesses;

    #[Test]
    public function everyTestThatEndsProcessesHasTheGuard(): void
    {
        self::assertTrue(self::forgetsTheGuard('<?php $tree->kill();') && self::forgetsTheGuard('<?php new \\' . Supervisor::class . '($limits);'), 'each one is found');
        self::assertSame([], array_keys(array_filter(SourceTree::files('tests'), self::forgetsTheGuard(...))), 'these need the trait EndsProcesses');
    }

    /** Infection sets INFECTION for each mutant. Nothing is mutated here, so without the guard the tests would only run. */
    #[Test]
    public function theGuardSkipsEveryTestOfItsClass(): void
    {
        $phpunit = dirname((string) new ReflectionClass(TestCase::class)->getFileName(), 3) . '/phpunit';
        $tests = SourceTree::ROOT . 'tests/';
        $program = new Program([PHP_BINARY, $phpunit, '--no-configuration', '--bootstrap', $tests . 'bootstrap.php', '--do-not-cache-result', '--stderr', $tests . 'Integration/Supervision/ProcessesTest.php'], ['INFECTION' => '1']);

        self::assertMatchesRegularExpression('/^Tests: (\d+), Assertions: 0, Skipped: \1\.$/m', $program->end());
    }

    /** Whether the code makes a supervisor, starts its command or calls kill(), the only ways to a signal, and does not use the trait. */
    private static function forgetsTheGuard(string $code): bool
    {
        $starts = [Supervisor::class, ...(str_contains($code, '/bin/mcp-supervise') ? [Program::class] : [])];
        $statements = new NodeTraverser(new NameResolver())->traverse(new ParserFactory()->createForHostVersion()->parse($code) ?? []);
        $find = new NodeFinder();

        return (array_any($find->findInstanceOf($statements, New_::class), static fn(New_ $new): bool => $new->class instanceof Name && in_array($new->class->toString(), $starts, true))
            || array_any($find->findInstanceOf($statements, MethodCall::class), static fn(MethodCall $call): bool => $call->name instanceof Identifier && $call->name->toLowerString() === 'kill'))
            && !array_any($find->findInstanceOf($statements, TraitUse::class), static fn(TraitUse $use): bool => in_array(EndsProcesses::class, array_map(strval(...), $use->traits), true));
    }
}
