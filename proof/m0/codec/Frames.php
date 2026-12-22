<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

/**
 * The stdio framing of MCP: one message per line, on two byte streams. A
 * line may arrive in pieces, or many lines at once. No more than the limit
 * and one read is ever buffered, and each byte is searched for a line break
 * once, however the client splits its writes.
 */
final class Frames
{
    /** The bytes of a message, 1 MiB. */
    public const int DEFAULT_LIMIT = 1_048_576;

    private const int CHUNK = 65_536;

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
    ) {
        stream_set_blocking($input, false);
    }

    /**
     * Waits for the next line. Null when the input has ended.
     */
    public function wait(): ?Frame
    {
        while (($frame = $this->take()) === null && !$this->ended) {
            $this->fill(seconds: null);
        }

        return $frame ?? $this->take();
    }

    /**
     * The next line, if all of it has already arrived. It reads no more than
     * one line of the limit, however much the client sends.
     */
    public function poll(): ?Frame
    {
        do {
            $frame = $this->take();
        } while ($frame === null && !$this->ended && $this->fill(seconds: 0) && !$this->dropping);

        return $frame;
    }

    /**
     * Writes one line whole. False when the client no longer reads. It waits
     * for room first: where both streams are one socket or one terminal, the
     * output does not block either.
     */
    public function write(string $json): bool
    {
        $bytes = $json . "\n";

        while ($bytes !== '') {
            $read = null;
            $write = [$this->output];
            $except = null;

            if ((int) @stream_select(read: $read, write: $write, except: $except, seconds: null) === 0) {
                continue;
            }

            $written = @fwrite($this->output, $bytes);

            if ($written === false || $written === 0) {
                return false;
            }

            $bytes = substr($bytes, $written);
        }

        return true;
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

        if ((int) @stream_select(read: $read, write: $write, except: $except, seconds: $seconds) === 0) {
            return false;
        }

        $chunk = (string) fread($this->input, self::CHUNK);
        $this->buffer .= $chunk;
        $this->ended = $chunk === '' && feof($this->input);

        return $chunk !== '' || $this->ended;
    }
}
