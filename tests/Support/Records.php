<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Contract\Logging\Logger;
use KaririCode\Contract\Logging\LogLevel;
use Stringable;

/**
 * A log in memory.
 */
final class Records implements Logger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $all = [];

    public function getName(): string
    {
        return 'test';
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(LogLevel $level, string|Stringable $message, array $context = []): void
    {
        $this->add($level->getLevel(), $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private function add(string $level, string|Stringable $message, array $context): void
    {
        $this->all[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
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

    /**
     * @param array<array-key, mixed> $context
     */
    public function emergency(string|Stringable $message, array $context = []): void
    {
        $this->add('emergency', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function alert(string|Stringable $message, array $context = []): void
    {
        $this->add('alert', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->add('critical', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function error(string|Stringable $message, array $context = []): void
    {
        $this->add('error', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function warning(string|Stringable $message, array $context = []): void
    {
        $this->add('warning', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function notice(string|Stringable $message, array $context = []): void
    {
        $this->add('notice', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function info(string|Stringable $message, array $context = []): void
    {
        $this->add('info', $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function debug(string|Stringable $message, array $context = []): void
    {
        $this->add('debug', $message, $context);
    }
}
