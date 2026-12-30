<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * A log in memory, and in a file when the process that writes it is ended.
 */
final class Records extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $all = [];

    /** The message whose record cannot be written. */
    public string $fails = '';

    /**
     * @param string $file where each record goes too, at once and as one line of JSON
     */
    public function __construct(private readonly string $file = '') {}

    /** The records among the lines that a server wrote on standard error. */
    public static function among(string $errors): self
    {
        $records = new self();

        foreach (explode("\n", $errors) as $line) {
            $record = json_decode($line, associative: true);

            if (is_array($record) && is_string($record['message'] ?? null) && is_array($record['context'] ?? null)) {
                $records->log($record['level'] ?? null, $record['message'], $record['context']);
            }
        }

        return $records;
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($this->fails === (string) $message) {
            throw new RuntimeException('The disk of the log is full.');
        }

        $record = ['level' => is_string($level) ? $level : get_debug_type($level), 'message' => (string) $message, 'context' => $context];
        $this->all[] = $record;

        if ($this->file !== '') {
            file_put_contents($this->file, json_encode($record, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);
        }
    }

    /**
     * @return list<string> the messages, in their order
     */
    public function messages(): array
    {
        return array_column($this->all, 'message');
    }

    /**
     * @return list<array<array-key, mixed>> what the records with this message say, in their order
     */
    public function of(string $message): array
    {
        return array_column(array_filter($this->all, static fn(array $record): bool => $record['message'] === $message), 'context');
    }

    /**
     * @return list<string> the outcomes of the calls, in their order
     */
    public function outcomes(): array
    {
        return array_map(static fn(array $context): string => is_string($context['outcome'] ?? null) ? $context['outcome'] : '', $this->of('MCP tool call'));
    }

    /**
     * @return list<array{mixed, mixed}> the person and the tenant of the calls that ended, in their order
     */
    public function callers(): array
    {
        return array_map(static fn(array $context): array => [$context['caller'] ?? null, $context['tenant'] ?? null], $this->of('MCP tool call'));
    }

    public function text(): string
    {
        return (string) json_encode($this->all, JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
