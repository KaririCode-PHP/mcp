<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Exception\SupervisionException;
use KaririCode\Mcp\ValueObject\SupervisedRun;
use KaririCode\Mcp\ValueObject\SupervisorLimits;

/**
 * Starts a server, stands between it and its client, and ends it, with every
 * process that it started, when it passes a limit: the time of a message, the
 * memory, what it writes, or its child processes. PHP cannot do that from
 * inside the server.
 *
 * It forwards opaque data. The server exchanges versioned acknowledgements
 * on private control pipes before and after each output epoch. What the server
 * wrote to its log before its end still goes on. The client sees the end of the
 * output, and starts the server again when it needs it.
 *
 * This stops accidents, not attacks: a process that leaves its parent, clears
 * its environment and closes what it got is not found, and memory is looked at
 * every 50 ms. A container with limits of the kernel is the control against both.
 *
 * Preconditions: Linux with /proc, and the extension posix; the command starts
 * the server itself, and not a shell; the host calls stop() when it is told to
 * end, as bin/mcp-supervise does for a signal.
 *
 * Thread-safety: one supervisor for one server.
 *
 * Side effects: starts processes and ends them; reads and writes the streams.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Core\Supervision\Supervisor;
 * use KaririCode\Mcp\Enum\SupervisedEnd;
 * use KaririCode\Mcp\ValueObject\SupervisorLimits;
 *
 * $limits = new SupervisorLimits(callMilliseconds: 5_000, memoryBytes: 268_435_456,
 *     writtenBytes: 1_048_576, processes: 0);
 * [$input, $output, $errors] = [tmpfile(), tmpfile(), tmpfile()];
 *
 * // a script that returns at once stands where bin/server.php of an application would
 * $run = (new Supervisor($limits))->run([PHP_BINARY, '-r', ''], $input, $output, $errors);
 *
 * assert($run->end === SupervisedEnd::Crashed);   // it never said that it was ready
 * ```
 *
 * References: KC-AI-007-R09; ADR-006, ADR-008.
 *
 * @internal
 */
final class Supervisor
{
    private bool $stopped = false;

    /**
     * @throws SupervisionException on a system where it could not end what the server started
     */
    public function __construct(private readonly SupervisorLimits $limits)
    {
        if (!extension_loaded('posix') || !is_readable('/proc/self/stat')) {
            throw SupervisionException::systemNotSupported();
        }
    }

    /**
     * Returns when the server is over, whoever ended it, and nothing that it
     * started is left.
     *
     * @param list<string> $command
     * @param resource     $input   what the client writes
     * @param resource     $output  what the client reads
     * @param resource     $errors  the log of the host
     *
     * @throws SupervisionException when the command does not start
     */
    public function run(array $command, mixed $input, mixed $output, mixed $errors): SupervisedRun
    {
        $mark = bin2hex(random_bytes(16));
        $process = @\proc_open(command: $command, descriptor_spec: [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'], ProcessTree::PULSE => ['pipe', 'w'], 4 => ['pipe', 'r']], pipes: $pipes, env_vars: [...getenv(), Pulse::VARIABLE => (string) ProcessTree::PULSE, Pulse::ACK => '4', Pulse::LIMIT => (string) $this->limits->callMilliseconds, ProcessTree::VARIABLE => $mark]);

        if (!is_resource($process)) {
            throw SupervisionException::serverNotStarted();
        }

        $tree = new ProcessTree(root: proc_get_status($process)['pid'], mark: $mark, pulse: fstat($pipes[ProcessTree::PULSE])['ino'] ?? null, outputInodes: [fstat($pipes[1])['ino'] ?? 0, fstat($pipes[2])['ino'] ?? 0]);
        $streams = [$input, $output, $errors];
        $blocking = array_map(static fn($stream): bool => stream_get_meta_data($stream)['blocked'], $streams);
        $line = new Line(input: new Flow($input, $pipes[0]), output: new Flow($pipes[1], $output), errors: new Flow($pipes[2], $errors), control: new ControlPipe($pipes[ProcessTree::PULSE], $pipes[4]));

        try {
            return $this->watch(process: $process, line: $line, watch: new Watch($this->limits, $tree), tree: $tree);
        } finally {
            $tree->kill();

            if ($line->inputClosed()) {
                unset($pipes[0]);
            }

            foreach ($pipes as $pipe) {
                fclose($pipe);
            }

            proc_close($process);

            foreach ($streams as $index => $stream) {
                stream_set_blocking($stream, $blocking[$index]);
            }
        }
    }

    /** Ends the server as soon as it can, for a host that was told to stop. */
    public function stop(): void
    {
        $this->stopped = true;
    }

    /**
     * @param resource $process
     */
    private function watch(mixed $process, Line $line, Watch $watch, ProcessTree $tree): SupervisedRun
    {
        $boundary = new EpochBoundary();
        $exit = null;

        while (true) {
            $status = proc_get_status($process);

            if (!$status['running'] && $exit === null) {
                $exit = $status['exitcode'];
                $watch->begin();
                $tree->kill();
            }

            $end = $this->cycle(line: $line, watch: $watch, boundary: $boundary, tree: $tree);

            if ($end !== null) {
                // With nobody left to write, what is still in the pipes is the last of it.
                $tree->kill();
                $line->finish($end, $this->limits->writtenBytes);

                return new SupervisedRun($end, null);
            }

            if ($line->control()->closed() || $exit !== null) {
                $watch->begin();
            }

            if ($exit !== null && $this->drained($line)) {
                return self::over($boundary, $exit);
            }
        }
    }

    /** PHP gives -1 for a process that a signal ended: that is no end by itself. */
    private static function over(EpochBoundary $boundary, int $exit): SupervisedRun
    {
        return $boundary->isClosed() && $exit >= 0
            ? new SupervisedRun(SupervisedEnd::Finished, $exit)
            : new SupervisedRun(SupervisedEnd::Crashed, null);
    }

    private function drained(Line $line): bool
    {
        return $line->isOver() && $line->control()->closed();
    }

    private function cycle(Line $line, Watch $watch, EpochBoundary $boundary, ProcessTree $tree): ?SupervisedEnd
    {
        $line->move($watch->pause());
        $this->boundIdleTime(line: $line, watch: $watch, boundary: $boundary);
        $end = $this->check($line, $watch);

        if ($end !== null) {
            return $end;
        }

        $record = $line->control()->take();

        if ($record !== null) {
            if (!$boundary->accept($record)) {
                return SupervisedEnd::Control;
            }
            $watch->begin();
        }

        if ($line->control()->broken()) {
            return SupervisedEnd::Control;
        }

        if ($line->control()->closed() && !$boundary->close()) {
            return SupervisedEnd::Crashed;
        }

        $line->flush();
        $end = $this->check($line, $watch);

        if ($end !== null) {
            return $end;
        }

        $this->boundIdleTime(line: $line, watch: $watch, boundary: $boundary);

        return $boundary->pending() === '' ? null : $this->acknowledge(line: $line, watch: $watch, boundary: $boundary, tree: $tree);
    }

    /**
     * A quiet server has all the time while its client can still ask. It has
     * the time of one call to deliver its last bytes, and to end once the
     * input is closed.
     */
    private function boundIdleTime(Line $line, Watch $watch, EpochBoundary $boundary): void
    {
        if ($boundary->isIdle()) {
            if ($line->hasPendingOutput() || $line->inputClosed()) {
                $watch->begin();
            } else {
                $watch->idle();
            }
        }
    }

    private function acknowledge(Line $line, Watch $watch, EpochBoundary $boundary, ProcessTree $tree): ?SupervisedEnd
    {
        if (!$line->quiescent()) {
            return $this->check($line, $watch);
        }

        $members = $tree->members();
        $end = $watch->inspect($members);

        if ($end !== null) {
            return $end;
        }

        if ($tree->hasOutputWriter($members)) {
            return $this->check($line, $watch) ?? SupervisedEnd::Leftover;
        }

        if (!$line->quiescent()) {
            return $this->check($line, $watch);
        }

        $end = $this->check($line, $watch);

        if ($end !== null) {
            return $end;
        }

        if (!$line->control()->acknowledge($boundary->pending())) {
            // A server that ended since its record was read does not read the answer.
            $line->control()->read();

            return $line->control()->closed() ? SupervisedEnd::Crashed : SupervisedEnd::Control;
        }

        $boundary->acknowledged();
        $line->reset();

        if ($boundary->isIdle()) {
            $watch->idle();
        }

        return null;
    }

    private function check(Line $line, Watch $watch): ?SupervisedEnd
    {
        return match (true) {
            $this->stopped => SupervisedEnd::Stopped,
            $line->isBroken() => SupervisedEnd::ClientGone,
            default => $watch->passed($line->written()),
        };
    }
}
