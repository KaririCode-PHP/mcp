<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use Closure;
use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\EndsProcesses;
use KaririCode\Mcp\Tests\Support\Program;
use KaririCode\Mcp\Tests\Support\Records;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * bin/mcp-supervise, as a client starts it in the place of the server.
 */
#[Group('fail-closed')]
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
final class CommandTest extends TestCase
{
    use EndsProcesses;

    /** They are for a test about something else, so a busy machine does not reach one of them first. */
    private const array LIMITS = ['call-seconds' => 30, 'memory-mib' => 512, 'written-mib' => 8, 'processes' => 0];

    /** The start of the server has it too, so it is not as short as a call that hangs would need. */
    private const array SHORT = ['call-seconds' => 2];

    /** The seconds that a child of this test sleeps: no other process has them. */
    private string $mark = '';

    protected function setUp(): void
    {
        $this->mark = '86399.' . random_int(100_000, 999_999);
    }

    #[Test]
    public function aClientTalksToTheServerBehindIt(): void
    {
        $program = self::supervised('misbehave.php');

        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        $line = $program->line();
        $errors = $program->end();

        self::assertNotNull($line);
        self::assertTrue(Answer::read($line)->at('result', 'structuredContent', 'done'));
        self::assertSame(['MCP tool call started', 'MCP tool call'], Records::among($errors)->messages());
        self::assertSame(7, $program->exitCode());
    }

    /**
     * @param array<string, int> $limits
     */
    #[Test]
    #[TestWith([['written-mib' => 1], 'write too much', 'writing'])]
    #[TestWith([['written-mib' => 1], 'write without end', 'writing'])]
    #[TestWith([['memory-mib' => 128], 'eat', 'memory'])]
    #[TestWith([['memory-mib' => 128], 'let a child eat', 'child processes'])]
    #[TestWith([['memory-mib' => 128, 'processes' => 1], 'let a child eat', 'memory'])]
    #[TestWith([['processes' => 0], 'start three', 'child processes'])]
    #[TestWith([['processes' => 2], 'start three', 'child processes'])]
    #[TestWith([['processes' => 0], 'leave a daemon', 'child processes'])]
    #[TestWith([['processes' => 0], 'leave a daemon without an environment', 'child processes'])]
    public function aServerThatPassesALimitIsEndedWithAllThatItStarted(array $limits, string $how, string $limit): void
    {
        $program = self::supervised('misbehave.php', limits: $limits);

        $program->write(Desk::line('misbehave', '{"how":"' . $how . '","mark":"' . $this->mark . '"}'));

        self::assertStringEndsWith("\nmcp-supervise: the server passed its limit of {$limit}, so it was ended with all that it started\n", $program->end());
        self::assertSame(1, $program->exitCode());
        self::assertSame(0, Program::running($this->mark));
    }

    /** 3.4 MiB for one server, and no message over its limit of 1 MiB. */
    #[Test]
    public function whatIsWrittenIsCountedForEachMessage(): void
    {
        $program = self::supervised('misbehave.php', limits: ['written-mib' => 1]);
        $program->write(implode("\n", array_map(static fn(int $id): string => Desk::line('misbehave', '{"how":"write a little"}', id: $id), range(1, 6))));

        $answers = array_map(static fn(): bool => Answer::read((string) $program->line())->isAnswer(), range(1, 6));

        self::assertSame(array_fill(0, 6, true), $answers);
        self::assertStringNotContainsString('mcp-supervise', $program->end());
        self::assertSame(7, $program->exitCode());
    }

    /** 900,000 bytes wait for it, more than all the pipes between the server and the client hold. */
    #[Test]
    public function aClientThatReadsNothingHoldsTheServerForTheTimeOfOneCall(): void
    {
        $program = self::supervised('misbehave.php', limits: self::SHORT);
        $began = hrtime(true);

        $program->write(Desk::line('misbehave', '{"how":"refuse at length"}'));

        self::assertStringEndsWith("\nmcp-supervise: the server passed its limit of time, so it was ended with all that it started\n", $program->end());
        self::assertLessThan(8_000, intdiv(hrtime(true) - $began, 1_000_000));
    }

    #[Test]
    public function aClientThatIsQuietForLongerThanACallMayTakeIsStillServed(): void
    {
        $program = self::supervised('misbehave.php', limits: self::SHORT);
        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        self::assertNotNull($program->line());

        self::assertTrue($program->isSilent(2.5));
        $program->write(Desk::line('misbehave', '{"how":"behave"}', id: 2));

        self::assertSame(2, Answer::read((string) $program->line())->at('id'));
        $program->end();
        self::assertSame(7, $program->exitCode());
    }

    #[Test]
    public function aServerThatNeverStartsIsEnded(): void
    {
        $program = new Program([...self::command(self::SHORT), PHP_BINARY, '-r', 'sleep(1_000);']);

        self::assertNull($program->line());
        self::assertSame("\nmcp-supervise: the server passed its limit of time, so it was ended with all that it started\n", $program->end());
    }

    /** What PHP says of the error comes first, so both lines together say what to correct. */
    #[Test]
    public function aServerWithAnErrorAtItsStartIsNotAFailureOfTheSupervisor(): void
    {
        $program = new Program([...self::command(), PHP_BINARY, '-d', 'display_errors=stderr', '-r', 'require "/no/such/autoload.php";']);

        self::assertNull($program->line());
        self::assertMatchesRegularExpression('~Failed opening required \'/no/such/autoload\.php\'.*\nmcp-supervise: the server ended before it was ready, while it served a message, or by a signal\n\z~s', $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /** Standard output is the stream of the messages, and PHP would write there that nobody reads standard error. */
    #[Test]
    public function aClientThatClosedStandardErrorReadsNothingOfIt(): void
    {
        $command = [PHP_BINARY, '-d', 'display_errors=1', ...array_slice(self::command(), 1), PHP_BINARY, '-r', 'usleep(200_000); exit(3);'];
        $program = new Program(['sh', '-c', '{ "$@" 2>&1 >&3 | true; } 3>&1', 'sh', ...$command]);

        self::assertNull($program->line());
        $program->end();
    }

    /** The supervisor knows the process and not the call, so the server writes the call down before it runs. */
    #[Test]
    #[TestWith(['hang', 'the server passed its limit of time, so it was ended with all that it started'])]
    #[TestWith(['exit', 'the server ended before it was ready, while it served a message, or by a signal'])]
    public function aCallThatIsCutLeavesTheRecordOfItsStartAndTheReason(string $how, string $reason): void
    {
        $trace = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01';
        $program = self::supervised('misbehave.php', limits: $how === 'hang' ? self::SHORT : []);
        $program->write(Desk::request('tools/call', '"name":"misbehave","arguments":{"how":"' . $how . '"}', meta: ',"traceparent":"' . $trace . '"'));
        self::assertNull($program->line());

        $errors = $program->end();
        $log = Records::among($errors);

        self::assertStringEndsWith("\nmcp-supervise: {$reason}\n", $errors);
        self::assertSame(1, $program->exitCode());
        self::assertSame(['MCP tool call started'], $log->messages());
        self::assertSame([['tool' => 'misbehave', 'caller' => 'ana', 'tenant' => 'acme', 'trace' => $trace]], $log->of('MCP tool call started'));
    }

    /** Between two messages nothing is in work, and the client still asks: it has to read that the server is gone. */
    #[Test]
    #[TestWith([SIGKILL])]
    #[TestWith([SIGSEGV])]
    public function aServerThatASignalEndsIsNoServerThatFinished(int $signal): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mcp-');
        $program = self::supervised('misbehave.php', ['MISBEHAVE_PID' => $file]);

        try {
            $program->write(Desk::line('misbehave', '{"how":"behave"}'));
            self::assertNotNull($program->line());
            self::assertTrue($program->isSilent(0.3), 'the message is over, and the server waits');

            posix_kill((int) file_get_contents($file), $signal);

            self::assertNull($program->line());
            self::assertStringEndsWith("\nmcp-supervise: the server ended before it was ready, while it served a message, or by a signal\n", $program->end());
            self::assertSame(1, $program->exitCode());
        } finally {
            unlink($file);
        }
    }

    /** Its client is gone, so nobody else would end it. The second time the client does not even read any more. */
    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function aServerThatDoesNotEndAfterItsInputIsEndedInTime(bool $gone): void
    {
        $program = self::supervised('misbehave.php', ['MISBEHAVE_END' => 'late'], self::SHORT, $this->mark);
        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        self::assertNotNull($program->line());
        self::assertSame(2, Program::running($this->mark), 'the supervisor and the server');

        if ($gone) {
            $program->closeOutput();
        }

        $errors = $program->end();

        self::assertStringEndsWith("\nmcp-supervise: the server passed its limit of time, so it was ended with all that it started\n", $errors);
        self::assertSame(1, $program->exitCode());
        self::assertSame(0, Program::running($this->mark));
    }

    /**
     * As in RestartTest, with the end that the supervisor makes: the server
     * hangs after the commit and never answers, and the next one has the result.
     */
    #[Test]
    public function aSupervisedEndLosesNoEffect(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mcp-');

        try {
            $call = Desk::line('open_invoice', '{"customer":"Bia","total":2500}', Desk::KEY);
            $first = self::supervised('server.php', ['DESK_DATABASE' => "sqlite:{$file}", 'DESK_DIES' => 'hang-after-commit'], self::SHORT);
            $first->write($call);
            self::assertNull($first->line());
            $first->end();
            self::assertSame(1, $first->exitCode());

            $second = self::supervised('server.php', ['DESK_DATABASE' => "sqlite:{$file}"]);
            $second->write($call);
            $line = $second->line();
            $second->end();

            self::assertNotNull($line);
            self::assertSame(1, Answer::read($line)->at('result', 'structuredContent', 'id'));
            self::assertSame(1, new Desk(database: "sqlite:{$file}")->rows('invoices'));
        } finally {
            $files = glob("{$file}*");
            array_map(unlink(...), $files === false ? [] : $files);
        }
    }

    /**
     * Without them a SIGTERM would end the supervisor alone, and leave a server
     * that hangs with its transaction open.
     */
    #[Test]
    #[TestWith(['pcntl_signal'])]
    #[TestWith(['pcntl_async_signals'])]
    public function itDoesNotStartWhereItCannotHearASignal(string $missing): void
    {
        $program = new Program([PHP_BINARY, '-d', "disable_functions={$missing}", ...array_slice(self::command(), 1), PHP_BINARY, '-r', 'echo "started\n";']);

        self::assertNull($program->line());
        self::assertSame("mcp-supervise: [MCP_5680] The supervisor needs the PHP extension pcntl: without it, whoever ends the supervisor leaves the server running.\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /** Nobody can hear a SIGKILL. Linux ends the server with its supervisor when the command of the server asks for it. */
    #[Test]
    public function aSupervisorThatIsKilledTakesTheServerWithIt(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mcp-');
        $server = 'file_put_contents($argv[1], getmypid()); while (true) { sleep(60); }';
        $program = new Program([...self::command(), 'setpriv', '--pdeathsig', 'KILL', PHP_BINARY, '-r', $server, $file]);

        try {
            $runs = static fn(): bool => preg_match('/\) [^ZX] /', (string) @file_get_contents('/proc/' . (int) file_get_contents($file) . '/stat')) === 1;
            self::assertTrue(self::soon($runs), 'the server runs');

            $program->signal(SIGKILL);

            self::assertTrue(self::soon(static fn(): bool => !$runs()));
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function aHostThatStopsItStopsTheServerToo(): void
    {
        $program = self::supervised('misbehave.php');
        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        $program->line();

        $program->signal(SIGTERM);

        self::assertNull($program->line());
        self::assertStringEndsWith("\nmcp-supervise: told to stop, so the server was ended with all that it started\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /** A program inherits what its host ignores. Without the status of the server its end would look like a crash. */
    #[Test]
    public function aHostThatIgnoresTheEndOfItsChildrenStillReadsTheStatusOfTheServer(): void
    {
        $host = 'pcntl_signal(SIGCHLD, SIG_IGN); pcntl_exec($argv[1], array_slice($argv, 2));';
        $program = new Program([PHP_BINARY, '-r', $host, '--', ...self::command(), PHP_BINARY, __DIR__ . '/../../Support/misbehave.php']);

        self::assertSame('', $program->end());
        self::assertSame(7, $program->exitCode());
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[TestWith([[]])]
    #[TestWith([['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--', PHP_BINARY]])]
    #[TestWith([['--call-seconds=soon', '--memory-mib=512', '--written-mib=8', '--processes=0', '--', PHP_BINARY]])]
    #[TestWith([['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--processes=0']])]
    #[TestWith([['--call-seconds=1', '--memory-mib=99999999999999', '--written-mib=8', '--processes=0', '--', PHP_BINARY]])]
    public function everyLimitHasToBeGiven(array $arguments): void
    {
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...$arguments]);

        self::assertStringStartsWith('usage: mcp-supervise', $program->end());
        self::assertSame(64, $program->exitCode());
    }

    #[Test]
    public function aLimitOutOfItsRangeIsRefused(): void
    {
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', '--call-seconds=0', '--memory-mib=1', '--written-mib=1', '--processes=0', '--', PHP_BINARY]);

        self::assertSame("mcp-supervise: [MCP_5602] A limit is out of its range. callMilliseconds goes from 1 to 86400000.\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /**
     * @param Closure(): bool $happened
     */
    private static function soon(Closure $happened): bool
    {
        for ($wait = 0; $wait < 500; ++$wait) {
            if ($happened()) {
                return true;
            }

            usleep(1_000);
        }

        return false;
    }

    /**
     * What stands in front of the command of a server.
     *
     * @param array<string, int> $limits those that are not of LIMITS
     *
     * @return list<string>
     */
    private static function command(array $limits = []): array
    {
        $limits = [...self::LIMITS, ...$limits];

        return [PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...array_map(static fn(string $name, int $limit): string => "--{$name}={$limit}", array_keys($limits), $limits), '--'];
    }

    /**
     * @param array<string, string> $environment
     * @param array<string, int>    $limits
     */
    private static function supervised(string $server, array $environment = [], array $limits = [], string $argument = ''): Program
    {
        return new Program([...self::command($limits), PHP_BINARY, __DIR__ . "/../../Support/{$server}", $argument], $environment);
    }
}
