<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * Bytes on their way from one stream to another. It holds no more than one
 * read: while the reader takes nothing, nothing else is read, and the writer
 * waits as it would without a supervisor in between.
 *
 * Preconditions: select() said that the stream is ready.
 *
 * Thread-safety: belongs to one supervisor.
 *
 * Side effects: reads the first stream and writes the second one.
 *
 * Example:
 *
 *     $flow = new Flow($fromTheServer, $toTheClient);
 *
 * References: ADR-006.
 *
 * @internal
 */
final class Flow
{
    private const int CHUNK = 65_536;

    /** What a pipe takes at once when it has room. */
    private const int PIECE = 4_096;

    private string $pending = '';

    private bool $ended = false;

    private bool $broken = false;

    private int $bytes = 0;

    /**
     * @param resource $from
     * @param resource $to
     */
    public function __construct(
        private readonly mixed $from,
        private readonly mixed $to,
    ) {
        stream_set_blocking($from, false);
        stream_set_blocking($to, false);
    }

    /**
     * @return resource|null the stream to read next, when there is room for more
     */
    public function source(): mixed
    {
        return $this->ended || $this->pending !== '' ? null : $this->from;
    }

    /**
     * @return resource|null the stream that has something to take
     */
    public function sink(): mixed
    {
        return $this->pending === '' ? null : $this->to;
    }

    public function read(): void
    {
        $chunk = @fread($this->from, self::CHUNK);

        // A stream that cannot be read brings nothing more, and select() would call it ready for ever.
        if ($chunk === false) {
            $this->broken = true;
            $this->ended = true;

            return;
        }
        $this->ended = $chunk === '' && feof($this->from);
        $this->pending .= $chunk;
        $this->bytes += strlen($chunk);
    }

    public function write(): void
    {
        $written = @fwrite($this->to, substr(string: $this->pending, offset: 0, length: self::PIECE));
        $closed = $written === 0 && feof($this->to);
        $this->broken = $written === false || $closed;
        $this->pending = $this->broken ? '' : substr($this->pending, (int) $written);
    }

    /** Tells the reader that nothing else comes. */
    public function close(): void
    {
        $stream = $this->to;
        fclose($stream);
    }

    /** Whether the first stream ended and the second one has all of it. */
    public function isOver(): bool
    {
        return $this->ended && $this->pending === '';
    }

    /** Whether nobody reads the second stream any more. */
    public function isBroken(): bool
    {
        return $this->broken;
    }

    /** The bytes that were read since the last reset(). */
    public function bytes(): int
    {
        return $this->bytes;
    }

    public function reset(): void
    {
        $this->bytes = 0;
    }
}
