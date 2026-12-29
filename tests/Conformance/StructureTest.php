<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use KaririCode\Mcp\Tests\Support\SourceTree;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §31: only an adapter knows an optional package, and nothing knows a database or a framework. */
final class StructureTest extends TestCase
{
    /** The roles that a folder of src/ may have. */
    private const array ROLES = [
        'Attribute', 'Configuration', 'Contract', 'Core', 'Enum', 'Event', 'Exception', 'Integration', 'Provider', 'ValueObject',
    ];

    /** What every part may use besides PHP and this package. */
    private const array CORE = ['KaririCode\Mcp\\', 'KaririCode\Contract\\', 'KaririCode\Exception\\', 'KaririCode\Serializer\\', 'Psr\Log\\'];

    /** The package that each adapter is for. */
    private const array ADAPTERS = [
        'Integration/Authorization/' => 'KaririCode\Authorization\\',
        'Integration/Idempotency/' => 'KaririCode\Idempotency\\',
        'Integration/OpenApi/' => 'KaririCode\OpenApi\\',
    ];

    #[Test]
    public function everyFolderHasARoleOfTheSpecification(): void
    {
        self::assertSame([], array_values(array_diff(self::folders('src'), self::ROLES)));
        self::assertSame(['Conformance', 'Integration', 'Support', 'Unit', 'fixtures'], self::folders('tests'));
    }

    #[Test]
    public function onlyAnAdapterKnowsAnOptionalPackageAndNothingKnowsADatabase(): void
    {
        $foreign = [];

        foreach (SourceTree::files('src') as $file => $code) {
            $adapted = array_filter(self::ADAPTERS, static fn(string $folder): bool => str_starts_with($file, $folder), ARRAY_FILTER_USE_KEY);
            $allowed = [...self::CORE, ...array_values($adapted)];

            foreach (self::names($code) as $name) {
                $global = !str_contains($name, '\\');

                if ($global ? str_starts_with($name, 'PDO') : !array_any($allowed, static fn(string $prefix): bool => str_starts_with($name, $prefix))) {
                    $foreign[] = "{$file}: {$name}";
                }
            }
        }

        self::assertSame([], $foreign);
    }

    #[Test]
    public function nothingUsesAnAdapterButAnAdapter(): void
    {
        foreach (SourceTree::files('src') as $file => $code) {
            $names = str_starts_with($file, 'Integration/') ? [] : self::names($code);

            self::assertSame([], array_filter($names, static fn(string $name): bool => str_starts_with($name, 'KaririCode\Mcp\Integration\\')), $file);
        }
    }

    #[Test]
    public function theProtocolIsKnownToTheCodecAndToTheServerOnly(): void
    {
        foreach (SourceTree::files('src') as $file => $code) {
            $outside = preg_match('~^(Contract|Enum|Exception|Integration|ValueObject)/~', $file) === 1;
            $codec = array_filter($outside ? self::names($code) : [], static fn(string $name): bool => str_starts_with($name, 'KaririCode\Mcp\Core\Codec\\'));

            self::assertSame([], $codec, $file);
        }
    }

    /** KC-AI-007-R11 is about HTTP. Here a client reaches the server over the streams of its process, and over nothing else. */
    #[Test]
    public function nothingOpensANetworkConnection(): void
    {
        $opened = [];

        foreach ([...SourceTree::files('src'), 'bin/mcp-supervise' => SourceTree::read('bin/mcp-supervise')] as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/\b(?:p?fsockopen|stream_socket_(?:client|server|accept)|socket_\w+|curl_\w+|gethostby\w+|dns_\w+|mail)\s*\(/i', $code, $file);
            preg_match_all('/\b(?:fopen|file_get_contents|file|readfile|copy)\((.{14})/', $code, $names);
            $opened = [...$opened, ...$names[1]];
        }

        self::assertNotSame([], $opened);
        self::assertSame([], array_values(array_filter($opened, static fn(string $name): bool => preg_match('~^[\'"](?:php://|/proc/|/dev/null)~', $name) !== 1)));
    }

    #[Test]
    public function anApplicationInstallsOnlyTheAdaptersThatItUses(): void
    {
        /** @var array{require: array<string, string>, suggest: array<string, string>} $manifest */
        $manifest = json_decode(SourceTree::read('composer.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['php', 'kariricode/contract', 'kariricode/exception', 'kariricode/serializer', 'psr/log'], array_keys($manifest['require']));
        self::assertSame(['ext-pcntl', 'ext-posix', 'kariricode/authorization', 'kariricode/idempotency', 'kariricode/openapi'], array_keys($manifest['suggest']));
    }

    /**
     * @return list<string> the folders directly below this one, sorted
     */
    private static function folders(string $folder): array
    {
        $folders = glob(SourceTree::ROOT . $folder . '/*', GLOB_ONLYDIR);
        self::assertIsArray($folders);

        return array_map(basename(...), $folders);
    }

    /**
     * @return list<string> every class, function and constant that a file names, in full
     */
    private static function names(string $code): array
    {
        $statements = new ParserFactory()->createForHostVersion()->parse($code) ?? [];
        $names = new NodeFinder()->findInstanceOf(new NodeTraverser(new NameResolver())->traverse($statements), Name\FullyQualified::class);

        return array_values(array_unique(array_map(static fn(Name $name): string => $name->toString(), $names)));
    }
}
