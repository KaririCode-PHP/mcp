<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Mcp\Exception\StreamsTakenException;

/**
 * Keeps standard input and output for the protocol. In PHP an echo, a
 * warning or a child process of any tool writes to descriptor 1, and a child
 * process reads the messages of the client from descriptor 0. The protocol
 * gets a copy of both. Descriptor 0 is then reopened on nothing, and
 * descriptor 1 on standard error.
 *
 * This stops accidents, not attacks: a child process still inherits the
 * copies, under other numbers. What goes to standard error is not redacted.
 *
 * Preconditions: of() takes two open streams that nothing else uses; claim()
 * needs STDIN and STDOUT.
 *
 * Thread-safety: belongs to one process, which has one pair of standard
 * streams.
 *
 * Side effects: claim() closes STDIN and STDOUT; of() has none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Core\Wire;
 *
 * [$input, $output] = [tmpfile(), tmpfile()];   // a socket of the host, or the files of a test
 * $wire = Wire::of($input, $output);
 *
 * assert($wire->input === $input && $wire->output === $output);
 * assert($wire->standIns === []);   // only Wire::claim() replaces STDIN and STDOUT
 * ```
 *
 * References: MCP 2026-07-28, stdio transport.
 *
 * @experimental
 */
final class Wire
{
    /**
     * @param resource       $input    the copy that the protocol reads from
     * @param resource       $output   the copy that the protocol writes to
     * @param list<resource> $standIns what has the numbers 0 and 1 now: whoever holds this object keeps them open
     */
    private function __construct(
        public readonly mixed $input,
        public readonly mixed $output,
        public readonly array $standIns,
    ) {}

    /**
     * Two streams that nothing else uses: a socket of the host, or the files
     * of a test.
     *
     * @param resource $input
     * @param resource $output
     */
    public static function of(mixed $input, mixed $output): self
    {
        return new self(input: $input, output: $output, standIns: []);
    }

    /**
     * Side effects: closes STDIN and STDOUT for the whole process, so only a
     * program that is nothing but a server may call it, once, before
     * anything is read or written.
     */
    public static function claim(): self
    {
        $input = fopen('php://fd/0', 'rb');
        $output = fopen('php://fd/1', 'wb');
        // What is opened next takes the lowest free number: 0, and then 1.
        $stdin = STDIN;
        fclose($stdin);
        $nothing = fopen('/dev/null', 'rb');
        $stdout = STDOUT;
        fclose($stdout);
        $errors = fopen('php://stderr', 'wb');

        return $input !== false && $output !== false && $nothing !== false && $errors !== false
            ? new self(input: $input, output: $output, standIns: [$nothing, $errors])
            : throw StreamsTakenException::forTheProtocol();
    }
}
