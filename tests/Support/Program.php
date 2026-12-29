<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use LogicException;

/**
 * A program that a test starts and talks to, line by line.
 */
final class Program
{
    /** @var resource */
    private readonly mixed $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    /** @var resource a file, so that a program that writes much there does not wait for the test */
    private readonly mixed $errors;

    private string $buffer = '';

    private int $exitCode = -1;

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    public function __construct(array $command, array $environment = [])
    {
        $this->errors = Talk::file();
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], $this->errors], $this->pipes, env_vars: [...getenv(), ...$environment]);
        $this->process = is_resource($process) ? $process : throw new LogicException('The program did not start.');
    }

    /**
     * The server of tests/Support/server.php.
     *
     * @param array<string, string> $environment
     */
    public static function server(array $environment): self
    {
        return new self([PHP_BINARY, __DIR__ . '/server.php'], $environment);
    }

    /** How many processes have the text in their command. A test gives it one that no other process has. */
    public static function running(string $mark): int
    {
        $files = glob('/proc/[0-9]*/cmdline');

        return count(array_filter($files === false ? [] : $files, static fn(string $file): bool => str_contains((string) @file_get_contents($file), $mark)));
    }

    public function write(string $line): void
    {
        fwrite($this->pipes[0], $line . "\n");
    }

    public function closeInput(): void
    {
        fclose($this->pipes[0]);
        unset($this->pipes[0]);
    }

    /** The client is not there any more to read an answer. */
    public function closeOutput(): void
    {
        fclose($this->pipes[1]);
        unset($this->pipes[1]);
    }

    /** The next line, or null when the program ended its output without one. */
    public function line(float $seconds = 20.0): ?string
    {
        $end = microtime(true) + $seconds;

        while (!str_contains($this->buffer, "\n")) {
            $read = [$this->pipes[1]];
            $none = null;

            if (microtime(true) > $end) {
                throw new LogicException('The program said nothing in time.');
            }

            if (stream_select($read, $none, $none, 0, 100_000) > 0) {
                $bytes = (string) fread($this->pipes[1], 65_536);

                if ($bytes === '' && feof($this->pipes[1])) {
                    return null;
                }

                $this->buffer .= $bytes;
            }
        }

        [$line, $this->buffer] = explode("\n", $this->buffer, 2);

        return $line;
    }

    /** Whether the program says nothing for so long. */
    public function isSilent(float $seconds): bool
    {
        $read = [$this->pipes[1]];
        $none = null;

        return $this->buffer === '' && stream_select($read, $none, $none, 0, (int) ($seconds * 1_000_000)) === 0;
    }

    /** Waits for the end, and gives what is on standard error. Its output stays open meanwhile, as with a client that is still there. */
    public function end(): string
    {
        if (isset($this->pipes[0])) {
            $this->closeInput();
        }

        $end = microtime(true) + 60.0;

        do {
            usleep(1_000);
            $status = proc_get_status($this->process);

            if ($status['running'] && microtime(true) > $end) {
                proc_terminate($this->process, 9);

                throw new LogicException('The program did not end in time.');
            }
        } while ($status['running']);

        $this->exitCode = $status['exitcode'];
        proc_close($this->process);
        rewind($this->errors);

        return (string) stream_get_contents($this->errors);
    }

    public function exitCode(): int
    {
        return $this->exitCode;
    }

    public function signal(int $signal): void
    {
        proc_terminate($this->process, $signal);
    }
}
