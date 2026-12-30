<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * The lines that arrived and wait for their turn, in the order they came.
 * They are kept as text and read again when their turn comes, because the
 * values of a message can take 110 times the memory of its text.
 *
 * @internal
 */
final class Inbox
{
    /** The lines that wait here; more of them wait in the pipe. */
    public const int MAX_LINES = 1_024;

    /** The bytes of their text, 8 MiB. The line that reaches it is still taken. */
    public const int MAX_BYTES = 8_388_608;

    /** @var list<array{id: int|string|null, line: Frame, passed: bool}> */
    private array $waiting = [];

    private int $bytes = 0;

    public function isFull(): bool
    {
        return count($this->waiting) >= self::MAX_LINES || $this->bytes >= self::MAX_BYTES;
    }

    /**
     * @param int|string|null $id the id of the message in the line, by which it can be cancelled
     */
    public function add(Frame $line, int|string|null $id): void
    {
        $this->waiting[] = ['id' => $id, 'line' => $line, 'passed' => false];
        $this->bytes += $line->bytes();
    }

    /**
     * Keeps the place of a line that has no answer, until what came before it is served. A client that sends nothing else
     * would hold a call for ever if such a line had no place.
     */
    public function pass(Frame $line): void
    {
        $this->waiting[] = ['id' => null, 'line' => $line, 'passed' => true];
        $this->bytes += $line->bytes();
    }

    /** @phpstan-impure */
    public function take(): ?Frame
    {
        do {
            $next = array_shift($this->waiting);
            $this->bytes -= $next === null ? 0 : $next['line']->bytes();
        } while ($next !== null && $next['passed']);

        return $next['line'] ?? null;
    }

    /**
     * Drops what waits under an id that was cancelled.
     */
    public function drop(int|string $id): void
    {
        $this->waiting = array_values(array_filter($this->waiting, static fn(array $entry): bool => $entry['id'] !== $id));
        $this->bytes = array_sum(array_map(static fn(array $entry): int => $entry['line']->bytes(), $this->waiting));
    }
}
