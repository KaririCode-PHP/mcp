<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration\Codec;

use KaririCode\Mcp\Proof\Server\DiagnosticTools;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the compatibility proof (proof/m0), on the codec alone: the
 * exact frames that answer each message, and the lines that any server of the
 * revision answers alike.
 */
final class ProofCasesTest extends TestCase
{
    private const string META = '{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}';

    private const string FROM = '{"io.modelcontextprotocol/serverInfo":{"name":"kariricode-mcp-m0-proof","version":"0.0.0"}}';

    /**
     * @param list<string> $lines
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('cases')]
    public function theAnswersAreTheseFrames(array $lines, array $expected): void
    {
        self::assertSame($expected, self::canonical(new Talk(new DiagnosticTools())->lines(implode("\n", $lines) . "\n")));
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function cases(): iterable
    {
        foreach (self::table('cases.json', 'cases') as $case) {
            $sent = array_key_exists('send', $case->members)
                ? array_map(self::filled(...), self::items($case->members['send']))
                : array_map(self::text(...), self::items($case->members['raw'] ?? null));

            yield self::text($case->members['name'] ?? null) => [$sent, self::canonical(array_map(self::filled(...), self::items($case->members['expect'] ?? null)))];
        }
    }

    #[Test]
    #[DataProvider('vectors')]
    public function theAnswerHasWhatEveryServerOfThisRevisionAnswers(string $line, ?JsonObject $expected): void
    {
        $lines = new Talk(new DiagnosticTools())->lines($line . "\n");

        if ($expected === null) {
            self::assertSame([], $lines);

            return;
        }

        $answer = count($lines) === 1 ? StrictJsonReader::read($lines[0]) : null;
        self::assertInstanceOf(JsonObject::class, $answer);
        self::assertSame(self::json($expected->members['id'] ?? null), self::json($answer->members['id'] ?? null));
        self::assertSame(array_key_exists('id', $expected->members), array_key_exists('id', $answer->members));
        self::assertHolds(new JsonObject(array_diff_key($expected->members, ['id' => 1, 'result' => 1])), $answer->members['error'] ?? new JsonObject(), 'the error');
        self::assertHolds($expected->members['result'] ?? new JsonObject(), $answer->members['result'] ?? new JsonObject(), 'the result');
    }

    /**
     * @return iterable<string, array{string, JsonObject|null}>
     */
    public static function vectors(): iterable
    {
        foreach (self::table('wire-vectors.json', 'vectors') as $vector) {
            $answer = $vector->members['answer'] ?? null;

            yield self::text($vector->members['name'] ?? null) => [self::text($vector->members['line'] ?? null), $answer instanceof JsonObject ? $answer : null];
        }
    }

    /** Every member that is expected is there, with that value; the server may say more. */
    private static function assertHolds(mixed $expected, mixed $actual, string $path): void
    {
        if (!$expected instanceof JsonObject) {
            self::assertSame(self::json($expected), self::json($actual), $path);

            return;
        }

        self::assertInstanceOf(JsonObject::class, $actual, $path);

        foreach ($expected->members as $name => $member) {
            self::assertHolds($member, $actual->members[$name] ?? null, "{$path}.{$name}");
        }
    }

    /**
     * @return iterable<JsonObject>
     */
    private static function table(string $file, string $name): iterable
    {
        $table = StrictJsonReader::read((string) file_get_contents(__DIR__ . '/../../../proof/m0/' . $file));

        foreach (self::items($table instanceof JsonObject ? $table->members[$name] ?? null : null) as $row) {
            yield $row instanceof JsonObject ? $row : throw new LogicException("{$file} has something else");
        }
    }

    /**
     * @return list<mixed>
     */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values($value) : throw new LogicException('Not a list.');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new LogicException('Not a text.');
    }

    /** The message as JSON, with what the table names put in its place. */
    private static function filled(mixed $message): string
    {
        $tools = self::json(new DiagnosticTools()->definitions());

        return strtr(self::json($message), ['"$meta"' => self::META, '"$from"' => self::FROM, '"$tools"' => $tools]);
    }

    /** Sorted by name and with every digit: an id may be an integer that canonical JSON refuses. */
    private static function json(mixed $value): string
    {
        if ($value instanceof JsonObject) {
            $members = array_map(static fn(int|string $name, mixed $member): string => json_encode((string) $name, JSON_THROW_ON_ERROR) . ':' . self::json($member), array_keys($value->members), $value->members);
            sort($members);

            return '{' . implode(',', $members) . '}';
        }

        return is_array($value) ? '[' . implode(',', array_map(self::json(...), $value)) . ']' : json_encode($value, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function canonical(array $lines): array
    {
        return array_map(static fn(string $line): string => self::json(StrictJsonReader::read($line)), $lines);
    }
}
