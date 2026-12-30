<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Mcp\Tests\Support\SourceTree;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The requirements of KC-AI-007, tests/traceability.csv, the security policy and the tests say the same. */
final class TraceabilityTest extends TestCase
{
    private const string SPECIFICATION = 'docs/spec/KC-AI-007.md';

    private const string TABLE = 'tests/traceability.csv';

    /** A method of a suite, or one of the two proofs that run outside of them. */
    private const string EVIDENCE = '#^(?:tests/(?:Unit|Integration|Conformance)/[A-Za-z/]+Test\.php::[a-zA-Z]+|proof/m[01]/run\.sh)$#';

    #[Test]
    public function everyRequirementHasItsAcceptanceAndItsEvidence(): void
    {
        $specification = SourceTree::read(self::SPECIFICATION);
        preg_match_all('/^- \*\*KC-AI-007-R(\d\d), /m', $specification, $requirements);
        preg_match_all('/^\| R(\d\d) \| /m', $specification, $scope);
        preg_match_all('/^\| KC-AI-007-T(\d\d) \| /m', $specification, $accepted);

        self::assertCount(12, $requirements[1]);
        self::assertSame($requirements[1], $scope[1]);
        self::assertSame($requirements[1], $accepted[1]);
        self::assertSame(
            array_map(static fn(string $number): string => "KC-AI-007-R{$number},KC-AI-007-T{$number}", $requirements[1]),
            array_values(array_unique(array_map(static fn(array $row): string => "{$row[0]},{$row[1]}", self::rows()))),
        );
    }

    #[Test]
    public function everyTestThatTheTableNamesExists(): void
    {
        foreach (self::rows() as [, , $oracle, $evidence]) {
            foreach (explode(' ', $evidence) as $proof) {
                self::assertMatchesRegularExpression(self::EVIDENCE, $proof, $oracle);
                [$file, $method] = [...explode('::', $proof), ''];
                self::assertFileExists(SourceTree::ROOT . $file, $oracle);
                self::assertStringContainsString($method === '' ? '' : "    public function {$method}(", SourceTree::read($file), $oracle);
            }
        }
    }

    #[Test]
    public function everyTestThatTheSecurityPolicyNamesExists(): void
    {
        preg_match_all('/`([A-Z][A-Za-z]+Test)::([a-zA-Z]+)`/', SourceTree::read('SECURITY.md'), $named, PREG_SET_ORDER);
        self::assertNotSame([], $named);
        $classes = [];

        foreach (SourceTree::files('tests') as $file => $code) {
            $classes[basename($file, '.php')] = $code;
        }

        foreach ($named as [$name, $class, $method]) {
            self::assertArrayHasKey($class, $classes, $name);
            self::assertStringContainsString("    public function {$method}(", $classes[$class], $name);
        }
    }

    /**
     * @return non-empty-list<array{string, string, string, string}> the requirement, its test, what the evidence shows, and the evidence
     */
    private static function rows(): array
    {
        $lines = explode("\n", trim(SourceTree::read(self::TABLE)));
        self::assertSame('requirement,test,oracle,evidence', array_shift($lines));
        $rows = [];

        foreach ($lines as $line) {
            $row = str_getcsv($line, escape: '');
            self::assertCount(4, $row, $line);
            $rows[] = [(string) $row[0], (string) $row[1], (string) $row[2], (string) $row[3]];
        }

        self::assertNotSame([], $rows);

        return $rows;
    }
}
