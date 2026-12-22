<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use RuntimeException;

/**
 * Keeps standard output for the protocol. The server may write nothing else
 * there, but in PHP an echo, a warning or a child process of any handler
 * would. The protocol gets a copy of descriptor 1, and descriptor 1 itself
 * is reopened on standard error, where all of that then goes.
 */
final class WireOutput
{
    /**
     * @param resource $stream   the copy that the protocol writes to
     * @param resource $diverted standard error under the number 1: whoever holds this object keeps it open
     */
    private function __construct(
        public readonly mixed $stream,
        public readonly mixed $diverted,
    ) {}

    /**
     * Side effects: closes STDOUT. Call it once, before anything is written.
     */
    public static function claim(): self
    {
        $stream = fopen('php://fd/1', 'wb');
        fclose(STDOUT);
        // dup() takes the lowest free number, which is now 1.
        $diverted = fopen('php://stderr', 'wb');

        return $stream !== false && $diverted !== false
            ? new self(stream: $stream, diverted: $diverted)
            : throw new RuntimeException('Standard output could not be set apart for the protocol.');
    }
}
