<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use KaririCode\Mcp\Core\Supervision\Supervisor;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Exception\SupervisionException;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\EndsProcesses;
use KaririCode\Mcp\Tests\Support\Program;
use KaririCode\Mcp\Tests\Support\Records;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\SupervisedRun;
use KaririCode\Mcp\ValueObject\SupervisorLimits;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * One test for each limit, against a server that is a process and passes it.
 * What the server started has to be gone each time.
 */
#[Group('fail-closed')]
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('posix')]
final class SupervisorTest extends TestCase
{
    use EndsProcesses;

    private const int MEBIBYTE = 1_048_576;

    /** The seconds that the children of this test sleep: no other process has them. */
    private string $mark = '';

    private string $output = '';

    private string $errors = '';

    protected function setUp(): void
    {
        $this->mark = '86399.' . random_int(100_000, 999_999);
    }

    #[Test]
    public function aServerThatKeepsItsLimitsIsLeftAlone(): void
    {
        $run = $this->supervise(['behave', 'nap', 'behave']);

        self::assertSame([SupervisedEnd::Finished, 7], [$run->end, $run->exitCode]);
        self::assertSame(3, substr_count($this->output, '"structuredContent":{"done":true}'));
        self::assertSame(array_merge(...array_fill(0, 3, ['MCP tool call started', 'MCP tool call'])), Records::among($this->errors)->messages(), 'the server knows that it is watched');
    }

    #[Test]
    #[TestWith(['hang'])]
    #[TestWith(['sleep'])]
    public function aCallThatDoesNotEndIsEnded(string $how): void
    {
        $began = hrtime(true);

        $run = $this->supervise(['behave', $how, 'behave'], callMilliseconds: 400);

        self::assertSame([SupervisedEnd::Time, null], [$run->end, $run->exitCode]);
        self::assertLessThan(3_000, intdiv(hrtime(true) - $began, 1_000_000));
        self::assertSame(1, substr_count($this->output, '"done":true'), 'the call before it was answered');
    }

    #[Test]
    public function aToolThatEndsTheProcessIsNotAnsweredAndNotTakenForTheEndOfTheServer(): void
    {
        $run = $this->supervise(['behave', 'exit', 'behave']);

        self::assertSame([SupervisedEnd::Crashed, null], [$run->end, $run->exitCode]);
        self::assertSame(1, substr_count($this->output, '"done":true'), 'the call before it was answered');
    }

    #[Test]
    public function theTimeIsOfOneMessageAndNotOfAll(): void
    {
        $run = $this->supervise(array_fill(0, 8, 'nap'), callMilliseconds: 500);

        self::assertSame(SupervisedEnd::Finished, $run->end);
        self::assertSame(8, substr_count($this->output, '"done":true'));
    }

    #[Test]
    #[TestWith(['eat'])]
    #[TestWith(['let a child eat'])]
    public function aServerThatTakesTooMuchMemoryIsEnded(string $how): void
    {
        $run = $this->supervise([$how], memoryBytes: 150 * self::MEBIBYTE, processes: 1);

        self::assertSame(SupervisedEnd::Memory, $run->end);
    }

    #[Test]
    #[TestWith(['write without end'])]
    #[TestWith(['print without end'])]
    public function aServerThatWritesTooMuchIsEnded(string $how): void
    {
        $run = $this->supervise([$how], writtenBytes: self::MEBIBYTE);

        self::assertSame(SupervisedEnd::Writing, $run->end);
        self::assertLessThan(2 * self::MEBIBYTE, strlen($this->errors));
    }

    #[Test]
    public function whatIsWrittenIsOfOneMessageToo(): void
    {
        $run = $this->supervise(array_fill(0, 5, 'write a little'), writtenBytes: self::MEBIBYTE);

        self::assertSame(SupervisedEnd::Finished, $run->end);
        self::assertGreaterThan(5 * 600_000, strlen($this->errors));
    }

    #[Test]
    #[TestWith(['start three'])]
    #[TestWith(['start three without an environment'])]
    public function aServerThatStartsTooManyProcessesIsEndedWithThem(string $how): void
    {
        $run = $this->supervise([$how, 'nap', 'nap', 'nap'], processes: 2);

        self::assertSame(SupervisedEnd::Processes, $run->end);
        self::assertSame(0, $this->left());
    }

    /** The client sees the end of the output, whatever a tool left behind with the streams in its hands. */
    #[Test]
    #[TestWith(['start three'])]
    #[TestWith(['leave a daemon'])]
    #[TestWith(['leave a daemon without an environment'])]
    #[TestWith(['leave a child on the streams'])]
    public function survivingSharedWritersPreventTheNextCall(string $how): void
    {
        $began = hrtime(true);

        $run = $this->supervise([$how, 'nap'], processes: 5);

        self::assertSame([SupervisedEnd::Leftover, null], [$run->end, $run->exitCode]);
        self::assertLessThanOrEqual(1, substr_count($this->output, '"done":true'));
        self::assertSame(0, $this->left());
        self::assertLessThan(4_000, intdiv(hrtime(true) - $began, 1_000_000));
    }

    #[Test]
    public function aGenuinelyIsolatedChildAllowsTheNextCall(): void
    {
        $run = $this->supervise(['isolated child', 'nap'], processes: 1);
        self::assertSame([SupervisedEnd::Finished, 7], [$run->end, $run->exitCode]);
        self::assertSame(2, substr_count($this->output, '"done":true'));
        self::assertSame(0, $this->left());
    }

    #[Test]
    #[TestWith(['leave a daemon'])]
    #[TestWith(['leave a daemon without an environment'])]
    public function aDaemonCountsAsAChild(string $how): void
    {
        self::assertSame(SupervisedEnd::Processes, $this->supervise([$how, 'nap', 'nap'], processes: 0)->end);
        self::assertSame(0, $this->left());
    }

    #[Test]
    public function aServerIsEndedWhenItsClientIsGone(): void
    {
        [$client, $ours] = Talk::pair();
        fclose($client);

        $run = $this->supervise(['behave', 'nap', 'nap'], output: $ours);

        self::assertSame([SupervisedEnd::ClientGone, null], [$run->end, $run->exitCode]);
    }

    #[Test]
    public function aHostThatStopsEndsTheServer(): void
    {
        $supervisor = new Supervisor(self::limits());
        $supervisor->stop();

        self::assertSame(SupervisedEnd::Stopped, $supervisor->run([PHP_BINARY, '-r', 'sleep(1000);'], Talk::file(), Talk::file(), Talk::file())->end);
    }

    /** It never says that it waits for a message, so its start is what takes too long. */
    #[Test]
    public function aServerThatDoesNotStartInTimeIsEnded(): void
    {
        $run = new Supervisor(self::limits(callMilliseconds: 200))->run([PHP_BINARY, '-r', 'sleep(1000);'], Talk::file(), Talk::file(), Talk::file());

        self::assertSame(SupervisedEnd::Time, $run->end);
    }

    #[Test]
    public function aCommandThatDoesNotExistIsAFailure(): void
    {
        $this->expectException(SupervisionException::class);

        new Supervisor(self::limits())->run(['/no/such/command'], Talk::file(), Talk::file(), Talk::file());
    }

    /**
     * @param list<string>  $calls
     * @param resource|null $output
     */
    private function supervise(array $calls, int $callMilliseconds = 10_000, int $memoryBytes = 1_024 * self::MEBIBYTE, int $writtenBytes = 64 * self::MEBIBYTE, int $processes = 0, mixed $output = null): SupervisedRun
    {
        [$input, $answers, $errors] = [Talk::file(), $output ?? Talk::file(), Talk::file()];

        foreach ($calls as $number => $how) {
            fwrite($input, Desk::line('misbehave', json_encode(['how' => $how, 'mark' => $this->mark], JSON_THROW_ON_ERROR), id: $number + 1) . "\n");
        }

        rewind($input);
        $run = new Supervisor(self::limits($callMilliseconds, $memoryBytes, $writtenBytes, $processes))->run([PHP_BINARY, __DIR__ . '/../../Support/misbehave.php'], $input, $answers, $errors);

        if ($output === null) {
            rewind($answers);
            $this->output = (string) stream_get_contents($answers);
        }

        rewind($errors);
        $this->errors = (string) stream_get_contents($errors);

        return $run;
    }

    private static function limits(int $callMilliseconds = 10_000, int $memoryBytes = 1_024 * self::MEBIBYTE, int $writtenBytes = 64 * self::MEBIBYTE, int $processes = 0): SupervisorLimits
    {
        return new SupervisorLimits($callMilliseconds, $memoryBytes, $writtenBytes, $processes);
    }

    /** How many processes of this test are alive. */
    private function left(): int
    {
        return Program::running($this->mark);
    }
}
