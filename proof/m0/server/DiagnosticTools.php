<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Server;

use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\ToolSet;
use KaririCode\Serializer\ValueObject\JsonObject;
use RuntimeException;

/**
 * The tools of the proof. Those named test_* are the ones that the official
 * conformance framework calls, with the content it asks for. Those named
 * proof_* put the codec under what a real tool may do to it.
 */
final class DiagnosticTools implements ToolSet
{
    private const array DESCRIPTIONS = [
        'test_simple_text' => 'Returns one text.',
        'test_image_content' => 'Returns one image.',
        'test_audio_content' => 'Returns one audio clip.',
        'test_embedded_resource' => 'Returns one embedded resource.',
        'test_multiple_content_types' => 'Returns a text, an image and a resource.',
        'test_error_handling' => 'Reports an error of its own.',
        'test_tool_with_progress' => 'Reports progress in three steps.',
        'test_missing_capability' => 'Needs a client that declares sampling.',
        'test_streaming_elicitation' => 'Answers at once: this server never sends a request.',
        'test_logging_tool' => 'Answers without a log message, which this server never sends.',
        'json_schema_2020_12_tool' => 'Tool with JSON Schema 2020-12 features',
        'proof_echo' => 'Returns its arguments as structured content.',
        'proof_prints' => 'Prints in every way PHP has, then answers.',
        'proof_reads_input' => 'Reads standard input in every way PHP has, then answers.',
        'proof_throws' => 'Throws an exception with a secret in its message.',
        'proof_unencodable' => 'Returns text that is not UTF-8.',
        'proof_waits' => 'Runs for the seconds it is told, 10 at most, or until it is cancelled.',
    ];

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const string WAV = 'UklGRiQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQAAAAA=';

    public function definitions(): array
    {
        return array_map(
            static fn(string $name): JsonObject => new JsonObject([
                'name' => $name,
                'description' => self::DESCRIPTIONS[$name],
                'inputSchema' => self::inputSchema($name),
            ]),
            array_keys(self::DESCRIPTIONS),
        );
    }

    public function has(string $name, ?string $trace): bool
    {
        return array_key_exists($name, self::DESCRIPTIONS);
    }

    public function requires(string $name): array
    {
        return $name === 'test_missing_capability' ? ['sampling'] : [];
    }

    public function changes(string $name): bool
    {
        return false;
    }

    public function call(string $name, Call $call): JsonObject
    {
        return match ($name) {
            'test_simple_text' => self::content(self::text('This is a simple text response for testing.')),
            'test_image_content' => self::content(self::image()),
            'test_audio_content' => self::content(new JsonObject(['type' => 'audio', 'data' => self::WAV, 'mimeType' => 'audio/wav'])),
            'test_embedded_resource' => self::content(self::resource()),
            'test_multiple_content_types' => self::content(self::text('Multiple content types test:'), self::image(), self::resource()),
            'test_error_handling' => new JsonObject([...self::content(self::text('This tool intentionally returns an error for testing'))->members, 'isError' => true]),
            'test_tool_with_progress' => self::withProgress($call),
            'test_missing_capability' => self::content(self::text('The client declares sampling.')),
            'test_streaming_elicitation', 'test_logging_tool', 'json_schema_2020_12_tool' => self::content(self::text(self::DESCRIPTIONS[$name])),
            'proof_echo' => new JsonObject([...self::content(self::text('echo'))->members, 'structuredContent' => $call->arguments]),
            'proof_prints' => self::prints(),
            'proof_reads_input' => self::readsInput(),
            'proof_unencodable' => self::content(self::text("Jos\xE9")),
            'proof_waits' => self::waits($call),
            default => throw new RuntimeException('password=hunter2'),
        };
    }

    private static function inputSchema(string $name): JsonObject
    {
        return match ($name) {
            'proof_echo' => new JsonObject(['type' => 'object']),
            'json_schema_2020_12_tool' => self::keywords(),
            default => new JsonObject(['type' => 'object', 'additionalProperties' => false]),
        };
    }

    /**
     * The schema that the framework looks for: every keyword has to survive.
     */
    private static function keywords(): JsonObject
    {
        $text = new JsonObject(['type' => 'string']);
        $required = static fn(string $name): JsonObject => new JsonObject(['required' => [$name]]);

        return new JsonObject([
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'type' => 'object',
            '$defs' => new JsonObject(['address' => new JsonObject([
                '$anchor' => 'addressDef',
                'type' => 'object',
                'properties' => new JsonObject(['street' => $text, 'city' => $text]),
            ])]),
            'properties' => new JsonObject([
                'name' => $text,
                'address' => new JsonObject(['$ref' => '#/$defs/address']),
                'contactMethod' => new JsonObject(['type' => 'string', 'enum' => ['phone', 'email']]),
                'phone' => $text,
                'email' => $text,
            ]),
            'allOf' => [new JsonObject(['anyOf' => [$required('phone'), $required('email')]])],
            'if' => new JsonObject([
                'properties' => new JsonObject(['contactMethod' => new JsonObject(['const' => 'phone'])]),
                'required' => ['contactMethod'],
            ]),
            'then' => $required('phone'),
            'else' => $required('email'),
            'additionalProperties' => false,
        ]);
    }

    private static function content(JsonObject ...$blocks): JsonObject
    {
        return new JsonObject(['content' => array_values($blocks), 'isError' => false]);
    }

    private static function text(string $text): JsonObject
    {
        return new JsonObject(['type' => 'text', 'text' => $text]);
    }

    private static function image(): JsonObject
    {
        return new JsonObject(['type' => 'image', 'data' => self::PNG, 'mimeType' => 'image/png']);
    }

    private static function resource(): JsonObject
    {
        return new JsonObject(['type' => 'resource', 'resource' => new JsonObject([
            'uri' => 'test://embedded-resource',
            'mimeType' => 'text/plain',
            'text' => 'This is an embedded resource content.',
        ])]);
    }

    private static function withProgress(Call $call): JsonObject
    {
        foreach ([0, 50, 100] as $done) {
            $call->progress($done, 100);
            usleep(20_000);
        }

        return self::content(self::text('Finished the three steps.'));
    }

    /**
     * Everything here would land on standard output, among the messages.
     */
    private static function prints(): JsonObject
    {
        echo "noise: echo\n";
        printf("noise: %s\n", 'printf');
        file_put_contents('php://output', "noise: php://output\n");
        file_put_contents('php://stdout', "noise: php://stdout\n");
        trigger_error('noise: warning', E_USER_WARNING);
        passthru('echo "noise: child process"');

        return self::content(self::text('Printed.'));
    }

    /**
     * A child process inherits standard input, and would read from it the
     * messages that arrive in the meantime.
     */
    private static function readsInput(): JsonObject
    {
        $read = shell_exec('sleep 1; cat 2>/dev/null') . file_get_contents('php://stdin');

        return self::content(self::text($read === '' ? 'Read nothing.' : 'Read what was not for it.'));
    }

    private static function waits(Call $call): JsonObject
    {
        $seconds = $call->arguments->members['seconds'] ?? 10;
        $until = hrtime(true) + (is_int($seconds) ? min($seconds, 10) : 10) * 1_000_000_000;
        $call->progress(0, 1);

        while (hrtime(true) < $until && !$call->isCancelled()) {
            usleep(5_000);
        }

        fwrite(STDERR, $call->isCancelled() ? "waits: cancelled\n" : "waits: ran to its end\n");

        return self::content(self::text('Waited.'));
    }
}
