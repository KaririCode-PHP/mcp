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
 * It passes the bytes on and reads none of them. The server says on a pipe of
 * its own when it serves a message. The client sees the end of the output, and
 * starts the server again when it needs it.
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
 *     $run = new Supervisor($limits)->run([PHP_BINARY, 'server.php'], STDIN, STDOUT, STDERR);
 *     $run->end;   // SupervisedEnd::Finished
 *
 * References: KC-AI-007-R09; ADR-006.
 *
 * @api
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
        $process = @proc_open(command: $command, descriptor_spec: [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'], ProcessTree::PULSE => ['pipe', 'w']], pipes: $pipes, env_vars: [...getenv(), Pulse::VARIABLE => (string) ProcessTree::PULSE, ProcessTree::VARIABLE => $mark]);

        if (!is_resource($process)) {
            throw SupervisionException::serverNotStarted();
        }

        $tree = new ProcessTree(root: proc_get_status($process)['pid'], mark: $mark, pulse: fstat($pipes[ProcessTree::PULSE])['ino'] ?? null);
        $line = new Line(input: new Flow($input, $pipes[0]), output: new Flow($pipes[1], $output), errors: new Flow($pipes[2], $errors), pulse: $pipes[ProcessTree::PULSE]);
        $end = $this->watch(process: $process, line: $line, watch: new Watch($this->limits, $tree));

        // What a tool left behind holds the streams, so it goes before the last bytes are passed on.
        $tree->kill();
        $status = proc_get_status($process);

        if ($end === SupervisedEnd::Finished) {
            $line->drain($this->limits->callMilliseconds);
        }

        proc_close($process);

        return new SupervisedRun($end, $end === SupervisedEnd::Finished ? $status['exitcode'] : null);
    }

    /** Ends the server as soon as it can, for a host that was told to stop. */
    public function stop(): void
    {
        $this->stopped = true;
    }

    /**
     * @param resource $process
     */
    private function watch(mixed $process, Line $line, Watch $watch): SupervisedEnd
    {
        while (proc_get_status($process)['running']) {
            $line->move($watch->pause());

            if ($watch->pulse($line->pulse())) {
                $line->reset();
            }

            $end = match (true) {
                $this->stopped => SupervisedEnd::Stopped,
                $line->isBroken() => SupervisedEnd::ClientGone,
                default => $watch->passed($line->written()),
            };

            if ($end !== null) {
                return $end;
            }
        }

        return SupervisedEnd::Finished;
    }
}
