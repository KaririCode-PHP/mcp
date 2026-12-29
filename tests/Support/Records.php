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
        return array_map(static fn(array $context): string => is_string($context['outcome'] ?? null) ? $context['outcome'] : '', $this->calls());
    }

    /**
     * @return list<array{mixed, mixed}> the person and the tenant of the calls, in their order
     */
    public function callers(): array
    {
        return array_map(static fn(array $context): array => [$context['caller'] ?? null, $context['tenant'] ?? null], $this->calls());
    }

    /**
     * @return list<array<array-key, mixed>> what the calls that ended recorded, in their order
     */
    private function calls(): array
    {
        return array_column(array_filter($this->all, static fn(array $record): bool => $record['message'] === 'MCP tool call'), 'context');
    }

    public function text(): string
    {
        return (string) json_encode($this->all, JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
