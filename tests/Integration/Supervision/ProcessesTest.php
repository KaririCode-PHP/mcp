<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration\Supervision;

use KaririCode\Mcp\Core\Supervision\ProcessTree;
use KaririCode\Mcp\Core\Supervision\Supervisor;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Exception\SupervisionException;
use KaririCode\Mcp\Tests\Support\EndsProcesses;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\SupervisorLimits;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The parts of the supervisor against small processes. The limits against a
 * whole server are in the conformance suite.
 */
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('posix')]
final class ProcessesTest extends TestCase
{
    use EndsProcesses;

    /** @var list<resource> */
    private array $processes = [];

    /** @var array<int, resource> those of the last one that started */
    private array $pipes = [];

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            new ProcessTree(proc_get_status($process)['pid'], 'none')->kill();
            proc_close($process);
        }
    }

    #[Test]
    public function aTreeHasTheChildrenAndWhoeverHasTheMark(): void
    {
        $root = $this->start(['sh', '-c', 'sleep 60 & env -i sleep 60 & wait'], []);
        $daemon = $this->start(['sleep', '60'], [ProcessTree::VARIABLE => 'mark']);
        $other = $this->start(['sleep', '60'], [ProcessTree::VARIABLE => 'mark2']);
        usleep(100_000);
        $tree = new ProcessTree($root, 'mark');

        $members = $tree->members();

        self::assertCount(4, $members);
        self::assertArrayHasKey($root, $members);
        self::assertArrayHasKey($daemon, $members);
        self::assertArrayNotHasKey($other, $members);
        self::assertGreaterThan(4 * 100_000, array_sum($members), 'each one has some pages');
        self::assertLessThan(4 * 50_000_000, array_sum($members));

        posix_kill($root, SIGKILL);
        usleep(50_000);
        self::assertCount(3, $tree->members(), 'who lost its parent is still in the tree');

        $tree->kill();
        self::assertSame([], $tree->members());
        self::assertTrue(posix_kill($other, 0), 'and nobody else was ended');
    }

    /** A daemon whose environment was cleared still holds what it got from the server. */
    #[Test]
    public function whoHoldsThePulseIsInTheTree(): void
    {
        $root = $this->start(['sleep', '60'], [], [3 => ['pipe', 'w']]);
        $pulse = $this->pipes[3];
        $daemon = $this->start(['sleep', '60'], [], [3 => $pulse]);
        $this->start(['sleep', '60'], [], [3 => ['pipe', 'w']]);
        usleep(100_000);

        self::assertSame([$root, $daemon], array_keys(new ProcessTree($root, 'none', fstat($pulse)['ino'] ?? null)->members()));
        self::assertSame([$root], array_keys(new ProcessTree($root, 'none')->members()));
    }

    /** The name of a program is its own, and can look like the numbers behind it. */
    #[Test]
    public function aProgramWithAStrangeNameIsStillInTheTree(): void
    {
        $file = sys_get_temp_dir() . '/a) Z 1 1 1 1';
        copy('/bin/sleep', $file);
        chmod($file, 0o755);

        try {
            $root = $this->start([$file, '60'], []);
            usleep(50_000);

            self::assertSame([$root], array_keys(new ProcessTree($root, 'none')->members()));
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function aProgramRunsUnderTheSupervisor(): void
    {
        [$input, $output, $errors] = [Talk::file(), Talk::file(), Talk::file()];
        fwrite($input, "hello\n");
        rewind($input);

        $code = 'require ' . var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true) . '; $pulse=\KaririCode\Mcp\Core\Codec\Pulse::toSupervisor(); $pulse->idle(); $pulse->busy(); echo trim(fgets(STDIN)) . " back\n"; fwrite(STDERR, "log\n"); $pulse->idle(); exit(3);';
        $run = new Supervisor(self::limits())->run([PHP_BINARY, '-r', $code], $input, $output, $errors);

        rewind($output);
        rewind($errors);
        self::assertSame([SupervisedEnd::Finished, 3], [$run->end, $run->exitCode]);
        self::assertSame(["hello back\n", "log\n"], [stream_get_contents($output), stream_get_contents($errors)]);

        // A terminal that stays as the supervisor needs it would fail the next program of its shell.
        self::assertSame([true, true, true], array_map(static fn($stream): bool => stream_get_meta_data($stream)['blocked'], [$input, $output, $errors]));
    }

    #[Test]
    public function aProgramThatPassesALimitIsEnded(): void
    {
        $run = new Supervisor(self::limits(callMilliseconds: 100))->run(['sleep', '60'], Talk::file(), Talk::file(), Talk::file());

        self::assertSame([SupervisedEnd::Time, null], [$run->end, $run->exitCode]);
    }

    #[Test]
    public function aSupervisorCanBeStopped(): void
    {
        $supervisor = new Supervisor(self::limits());
        $supervisor->stop();

        self::assertSame(SupervisedEnd::Stopped, $supervisor->run(['sleep', '60'], Talk::file(), Talk::file(), Talk::file())->end);
    }

    #[Test]
    public function aCommandThatIsNotThereIsAFailure(): void
    {
        $this->expectException(SupervisionException::class);

        new Supervisor(self::limits())->run(['/no/such/command'], Talk::file(), Talk::file(), Talk::file());
    }

    private static function limits(int $callMilliseconds = 5_000): SupervisorLimits
    {
        return new SupervisorLimits($callMilliseconds, memoryBytes: 1_073_741_824, writtenBytes: 1_000, processes: 5);
    }

    /**
     * @param list<string>                      $command
     * @param array<string, string>             $environment
     * @param array<int, list<string>|resource> $more        descriptors beside the three
     */
    private function start(array $command, array $environment, array $more = []): int
    {
        $process = proc_open($command, [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w'], ...$more], $this->pipes, env_vars: ['PATH' => (string) getenv('PATH'), ...$environment]);
        self::assertIsResource($process);
        $this->processes[] = $process;

        return proc_get_status($process)['pid'];
    }
}
