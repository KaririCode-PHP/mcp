<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration\Supervision;

use KaririCode\Mcp\Core\Supervision\ProcessTree;
use KaririCode\Mcp\Core\Supervision\Supervisor;
use KaririCode\Mcp\Core\Supervision\Watch;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Exception\SupervisionException;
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
final class WatchTest extends TestCase
{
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
    public function theTimeIsOfTheMessageThatIsServed(): void
    {
        $watch = $this->watch(callMilliseconds: 60);

        self::assertNull($watch->passed(0));
        usleep(70_000);
        self::assertSame(SupervisedEnd::Time, $watch->passed(0), 'before its first pulse it is starting');

        $watch->idle();
        self::assertNull($watch->passed(0), 'nothing is served');
        $watch->begin();
        self::assertNull($watch->passed(0));
        usleep(40_000);
        $watch->begin();
        usleep(30_000);
        self::assertSame(SupervisedEnd::Time, $watch->passed(0), 'end/drain does not reset the call deadline');
        $watch->idle();
        self::assertNull($watch->passed(0));
        $watch->begin();
        self::assertNull($watch->passed(0), 'a subsequent acknowledged call has its own deadline');
    }

    #[Test]
    public function theBytesHaveTheirLimit(): void
    {
        $watch = $this->watch(writtenBytes: 10);

        self::assertNull($watch->passed(10));
        self::assertSame(SupervisedEnd::Writing, $watch->passed(11));
    }

    #[Test]
    public function theProcessesAndTheirMemoryAreCounted(): void
    {
        self::assertNull($this->watch(processes: 1)->passed(0));
        self::assertSame(SupervisedEnd::Processes, $this->watch(processes: 0)->passed(0));
        self::assertSame(SupervisedEnd::Memory, $this->watch(memoryBytes: 100_000)->passed(0));
    }

    /** /proc is not read again at once, and sooner while a message is served. */
    #[Test]
    public function aWatchPausesBetweenTwoLooks(): void
    {
        $watch = $this->watch(processes: 1);
        $watch->idle();
        self::assertNull($watch->passed(0));
        self::assertGreaterThan(500_000, $watch->pause());
        self::assertLessThanOrEqual(1_000_000, $watch->pause());

        $watch->begin();
        self::assertSame(10_000, $watch->pause());
        $watch->idle();
        self::assertLessThanOrEqual(50_000, $watch->pause(), 'what a message left behind is looked for soon');
    }

    /** The look at the end of a message counts as one too. */
    #[Test]
    public function aLookOutsideOfItsTurnMovesTheNextOne(): void
    {
        $watch = $this->watch(processes: 1);
        $watch->idle();
        self::assertNull($watch->inspect([]));
        self::assertGreaterThan(500_000, $watch->pause());

        $watch->begin();
        self::assertNull($watch->inspect([]));
        $watch->idle();
        self::assertGreaterThan(10_000, $watch->pause());
        self::assertLessThanOrEqual(50_000, $watch->pause());
        self::assertSame(SupervisedEnd::Processes, $watch->inspect([1 => 1, 2 => 1, 3 => 1]));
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

    private function watch(int $callMilliseconds = 5_000, int $memoryBytes = 1_073_741_824, int $writtenBytes = 1_000, int $processes = 5): Watch
    {
        $root = $this->start(['sh', '-c', 'sleep 60 & wait'], []);
        usleep(50_000);

        return new Watch(self::limits($callMilliseconds, $memoryBytes, $writtenBytes, $processes), new ProcessTree($root, 'none'));
    }

    private static function limits(int $callMilliseconds = 5_000, int $memoryBytes = 1_073_741_824, int $writtenBytes = 1_000, int $processes = 5): SupervisorLimits
    {
        return new SupervisorLimits($callMilliseconds, $memoryBytes, $writtenBytes, $processes);
    }

    /**
     * @param list<string>                      $command
     * @param array<string, string>             $environment
     * @param array<int, list<string>|resource> $more        descriptors beside the three
     */
    private function start(array $command, array $environment, array $more = []): int
    {
        if (getenv('INFECTION') !== false) {
            self::markTestSkipped('A mutant of ProcessTree can end every process of its user, so none of them runs.');
        }

        $process = proc_open($command, [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w'], ...$more], $this->pipes, env_vars: ['PATH' => (string) getenv('PATH'), ...$environment]);
        self::assertIsResource($process);
        $this->processes[] = $process;

        return proc_get_status($process)['pid'];
    }
}
