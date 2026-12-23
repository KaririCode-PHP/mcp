<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * A log in memory.
 */
final class Records extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $all = [];

    /** The message whose record cannot be written. */
    public string $fails = '';

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($this->fails === (string) $message) {
            throw new RuntimeException('The disk of the log is full.');
        }

        $this->all[] = ['level' => is_string($level) ? $level : get_debug_type($level), 'message' => (string) $message, 'context' => $context];
    }

    /**
     * @return list<string> the outcomes of the calls, in their order
     */
    public function outcomes(): array
    {
        $calls = array_filter($this->all, static fn(array $record): bool => $record['message'] === 'MCP tool call');

        return array_values(array_map(static fn(array $record): string => is_string($record['context']['outcome'] ?? null) ? $record['context']['outcome'] : '', $calls));
    }

    public function text(): string
    {
        return (string) json_encode($this->all, JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
