<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use Closure;
use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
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
    private const array LIMITS = ['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--processes=0'];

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

    #[Test]
    #[TestWith(['hang', 'the server passed its limit of time, so it was ended with all that it started'])]
    #[TestWith(['exit', 'the server ended before it was ready, or while it served a message'])]
    public function theReasonOfAnEndIsSaidOnStandardError(string $how, string $reason): void
    {
        $program = self::supervised('misbehave.php');

        $program->write(Desk::line('misbehave', '{"how":"' . $how . '"}'));

        self::assertNull($program->line());
        self::assertStringEndsWith("\nmcp-supervise: {$reason}\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /** What PHP says of the error comes first, so both lines together say what to correct. */
    #[Test]
    public function aServerWithAnErrorAtItsStartIsNotAFailureOfTheSupervisor(): void
    {
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...self::LIMITS, '--', PHP_BINARY, '-d', 'display_errors=stderr', '-r', 'require "/no/such/autoload.php";']);

        self::assertNull($program->line());
        self::assertMatchesRegularExpression('~Failed opening required \'/no/such/autoload\.php\'.*\nmcp-supervise: the server ended before it was ready, or while it served a message\n\z~s', $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /** The supervisor knows the process and not the call, so the server writes the call down before it runs. */
    #[Test]
    #[TestWith(['hang'])]
    #[TestWith(['exit'])]
    public function aCallThatIsCutLeavesTheRecordOfItsStart(string $how): void
    {
        $trace = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01';
        $program = self::supervised('misbehave.php');
        $program->write(Desk::request('tools/call', '"name":"misbehave","arguments":{"how":"' . $how . '"}', meta: ',"traceparent":"' . $trace . '"'));
        self::assertNull($program->line());

        $log = Records::among($program->end());

        self::assertSame(['MCP tool call started'], $log->messages());
        self::assertSame([['tool' => 'misbehave', 'caller' => 'ana', 'tenant' => 'acme', 'trace' => $trace]], $log->of('MCP tool call started'));
    }

    /** Its client is gone, so nobody else would end it. */
    #[Test]
    public function aServerThatDoesNotEndAfterItsInputIsEndedInTime(): void
    {
        $mark = '86399.' . random_int(100_000, 999_999);
        $program = self::supervised('misbehave.php', ['MISBEHAVE_END' => 'late'], $mark);
        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        self::assertNotNull($program->line());
        self::assertSame(2, Program::running($mark), 'the supervisor and the server');
        $began = hrtime(true);

        $errors = $program->end();

        self::assertStringEndsWith("\nmcp-supervise: the server passed its limit of time, so it was ended with all that it started\n", $errors);
        self::assertSame(1, $program->exitCode());
        self::assertLessThan(3_000, intdiv(hrtime(true) - $began, 1_000_000));
        self::assertSame(0, Program::running($mark));
    }

    /**
     * REUSE-NEG-05 once more, with the end that the supervisor makes: the
     * server hangs after the commit and never answers, and the next one has the
     * result.
     */
    #[Test]
    public function aSupervisedEndLosesNoEffect(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mcp-');

        try {
            $call = Desk::line('open_invoice', '{"customer":"Bia","total":2500}', Desk::KEY);
            $first = self::supervised('server.php', ['DESK_DATABASE' => "sqlite:{$file}", 'DESK_DIES' => 'hang-after-commit']);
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
        $program = new Program([PHP_BINARY, '-d', "disable_functions={$missing}", __DIR__ . '/../../../bin/mcp-supervise', ...self::LIMITS, '--', PHP_BINARY, '-r', 'echo "started\n";']);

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
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...self::LIMITS, '--', 'setpriv', '--pdeathsig', 'KILL', PHP_BINARY, '-r', $server, $file]);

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
     * @param array<string, string> $environment
     */
    private static function supervised(string $server, array $environment = [], string ...$arguments): Program
    {
        return new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...self::LIMITS, '--', PHP_BINARY, __DIR__ . "/../../Support/{$server}", ...array_values($arguments)], $environment);
    }
}
