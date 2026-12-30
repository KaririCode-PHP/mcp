<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * The stdio framing of MCP: one message per line, on two byte streams. A
 * line may arrive in pieces, or many lines at once. No more than the limit
 * and one read is ever buffered, and each byte is searched for a line break
 * once, however the client splits its writes.
 *
 * @internal
 */
final class Frames
{
    /** The bytes of a message, 1 MiB. */
    public const int DEFAULT_LIMIT = 1_048_576;

    private const int CHUNK = 65_536;

    /** What a pipe takes at once when it has room, so that no write waits for the client. */
    private const int PIECE = 4_096;

    private string $buffer = '';

    /** Where the first line that was not returned yet starts. */
    private int $start = 0;

    /** Up to where the buffer was searched for a line break. */
    private int $searched = 0;

    /** Whether the rest of a line that was too long is still to be dropped. */
    private bool $dropping = false;

    private bool $ended = false;

    /**
     * @param resource $input
     * @param resource $output
     */
    public function __construct(
        private readonly mixed $input,
        private readonly mixed $output,
        public readonly int $limit = self::DEFAULT_LIMIT,
        private readonly int $writeMilliseconds = 10_000,
    ) {
        stream_set_blocking($input, false);
    }

    /**
     * Waits for the next line. Null when the input has ended.
     *
     * @phpstan-impure
     */
    public function wait(): ?Frame
    {
        $frame = $this->take();

        while ($frame === null && !$this->ended) {
            $this->fill(seconds: null);
            $frame = $this->take();
        }

        return $frame;
    }

    /**
     * The next line, if all of it has already arrived. It reads no more than
     * one line of the limit, however much the client sends.
     *
     * @phpstan-impure
     */
    public function poll(): ?Frame
    {
        do {
            $frame = $this->take();
        } while ($frame === null && !$this->ended && $this->fill(seconds: 0) && !$this->dropping);

        return $frame;
    }

    /**
     * Writes one line whole. False when the client is gone, or did not take
     * all of it in the time of the limit: the server gives up on the client.
     */
    public function write(string $json): bool
    {
        $bytes = $json . "\n";
        $deadline = hrtime(true) + $this->writeMilliseconds * 1_000_000;
        $sent = 0;

        while ($sent < strlen($bytes)) {
            $written = $this->hasRoom($deadline) ? @fwrite($this->output, substr(string: $bytes, offset: $sent, length: self::PIECE)) : false;

            if ($written === false || $written === 0) {
                return false;
            }

            $sent += $written;
        }

        return true;
    }

    /**
     * Waits until the output takes a piece, and no longer than the deadline.
     */
    private function hasRoom(int $deadline): bool
    {
        while (($left = $deadline - hrtime(true)) > 0) {
            $read = null;
            $write = [$this->output];
            $except = null;

            if ((int) @\stream_select(read: $read, write: $write, except: $except, seconds: intdiv($left, 1_000_000_000), microseconds: intdiv($left % 1_000_000_000, 1_000)) > 0) {
                return true;
            }
        }

        return false;
    }

    private function take(): ?Frame
    {
        $end = strpos(haystack: $this->buffer, needle: "\n", offset: $this->searched);

        if ($end === false) {
            return $this->unfinished();
        }

        $text = substr(string: $this->buffer, offset: $this->start, length: $end - $this->start);
        $this->start = $end + 1;
        $this->searched = $this->start;

        if ($this->dropping) {
            $this->dropping = false;

            return $this->take();
        }

        return new Frame(strlen($text) > $this->limit ? null : $text);
    }

    /**
     * What to make of a line that has not ended: it is already too long, it is
     * the last one of an input that ended, or its rest is still to come.
     */
    private function unfinished(): ?Frame
    {
        $line = $this->start === 0 ? $this->buffer : substr($this->buffer, $this->start);
        $tooLong = strlen($line) > $this->limit;
        $last = $this->ended && $line !== '';
        $keep = !$this->dropping && !$tooLong && !$last;
        $frame = $this->dropping || $keep ? null : new Frame($tooLong ? null : $line);

        $this->dropping = $this->dropping || $tooLong;
        $this->buffer = $keep ? $line : '';
        $this->start = 0;
        $this->searched = strlen($this->buffer);

        return $frame;
    }

    /**
     * Whether anything arrived, the end of the input included.
     */
    private function fill(?int $seconds): bool
    {
        $read = [$this->input];
        $write = null;
        $except = null;

        if ((int) @\stream_select(read: $read, write: $write, except: $except, seconds: $seconds) === 0) {
            return false;
        }

        // An input that cannot be read has ended: select() would call it ready for ever.
        $chunk = @fread($this->input, self::CHUNK);
        $this->ended = $chunk === false || ($chunk === '' && feof($this->input));
        $this->buffer .= (string) $chunk;

        return $chunk !== '' || $this->ended;
    }
}
