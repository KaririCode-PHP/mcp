<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use KaririCode\Mcp\Core\Supervision\Supervisor;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Tests\Support\EndsProcesses;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\SupervisorLimits;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('posix')]
final class EpochTest extends TestCase
{
    use EndsProcesses;

    /** A server that is ready for its first message. */
    private const string WAITS = <<<'PEER'
        $events = fopen("php://fd/3", "wb");
        $acks = fopen("php://fd/4", "rb");
        fwrite($events, "1H0000000000");
        if (fread($acks, 12) !== "1h0000000000") exit(70);

        PEER;

    /** And one that serves it. */
    private const string SERVES = self::WAITS . <<<'PEER'
        fwrite($events, "1B0000000001");
        if (fread($acks, 12) !== "1b0000000001") exit(71);

        PEER;

    /** @param list<array{int,int}> $epochs */
    #[Test]
    #[TestWith([[[96, 0], [96, 0]], 'normal', SupervisedEnd::Finished, 192, true])]
    #[TestWith([[[160, 0], [32, 0]], 'normal', SupervisedEnd::Writing, 128, false])]
    #[TestWith([[[64, 64]], 'normal', SupervisedEnd::Finished, 128, false])]
    #[TestWith([[[64, 65]], 'normal', SupervisedEnd::Writing, 128, false])]
    #[TestWith([[[4096, 0]], 'normal', SupervisedEnd::Writing, 128, false])]
    #[TestWith([[[0, 4096]], 'normal', SupervisedEnd::Writing, 128, false])]
    #[TestWith([[[96, 0], [64, 65]], 'normal', SupervisedEnd::Writing, 224, true])]
    #[TestWith([[[32, 32]], 'active-eof', SupervisedEnd::Crashed, 64, false])]
    #[TestWith([[[32, 32]], 'final-tail', SupervisedEnd::Writing, 192, false])]
    #[TestWith([[[32, 32]], 'quiet-idle', SupervisedEnd::Finished, 64, false])]
    public function bytesBelongToExactlyOneAcknowledgedEpoch(array $epochs, string $mode, SupervisedEnd $expected, int $max, bool $second): void
    {
        $marker = tempnam(sys_get_temp_dir(), 'mcp-epoch-');
        self::assertNotFalse($marker);
        // The client is there and says nothing: a closed input would bound the idle time too.
        [[$input, $client], $output, $errors] = [Talk::pair(), Talk::file(), Talk::file()];

        try {
            $run = self::supervisor()->run(command: self::command(epochs: $epochs, mode: $mode, marker: $marker), input: $input, output: $output, errors: $errors);
            $out = ftell($output);
            $err = ftell($errors);
            self::assertNotFalse($out);
            self::assertNotFalse($err);
            $delivered = $out + $err;
            self::assertSame($expected, $run->end);
            self::assertLessThanOrEqual($max, $delivered);
            self::assertSame($second, file_get_contents($marker) !== '');
            if (in_array(needle: $expected, haystack: [SupervisedEnd::Finished, SupervisedEnd::Crashed], strict: true)) {
                self::assertSame($max, $delivered);
            }
        } finally {
            unlink($marker);
            fclose($input);
            fclose($client);
            fclose($output);
            fclose($errors);
        }
    }

    #[Test]
    public function aBlockedClientPreventsASecondDispatch(): void
    {
        [$output, $peer] = self::blockedOutput();
        $marker = tempnam(sys_get_temp_dir(), 'mcp-epoch-');
        self::assertNotFalse($marker);

        try {
            $start = hrtime(true);
            $run = self::supervisor()->run(command: self::command(epochs: [[96, 0], [32, 0]], mode: 'normal', marker: $marker), input: Talk::file(), output: $output, errors: Talk::file());
            self::assertSame(SupervisedEnd::Time, $run->end);
            self::assertSame('', file_get_contents($marker));
            self::assertLessThan(3_000, intdiv(hrtime(true) - $start, 1_000_000));
        } finally {
            unlink($marker);
            fclose($output);
            fclose($peer);
        }
    }

    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function blockedIdleOutputCannotWaitForTheServerToExit(bool $stderr): void
    {
        [$output, $peer] = self::blockedOutput();
        $marker = tempnam(sys_get_temp_dir(), 'mcp-idle-');
        self::assertNotFalse($marker);
        $code = <<<'PEER'
            $events = fopen("php://fd/3", "wb");
            $acks = fopen("php://fd/4", "rb");
            fwrite($events, "1H0000000000");
            if (fread($acks, 12) !== "1h0000000000") exit(70);
            fwrite($argv[2] === "stderr" ? STDERR : STDOUT, "idle");
            usleep(1200000);
            file_put_contents($argv[1], "survived");
            PEER;

        try {
            $run = self::supervisor()->run(command: [PHP_BINARY, '-r', $code, $marker, $stderr ? 'stderr' : 'stdout'], input: Talk::file(), output: $stderr ? Talk::file() : $output, errors: $stderr ? $output : Talk::file());
            self::assertSame(SupervisedEnd::Time, $run->end);
            self::assertSame('', file_get_contents($marker), 'the idle delivery has its own deadline');
        } finally {
            unlink($marker);
            fclose($output);
            fclose($peer);
        }
    }

    #[Test]
    public function deliveredIdleOutputDoesNotConsumeAQuietIdlePeriod(): void
    {
        $code = <<<'PEER'
            $events = fopen("php://fd/3", "wb");
            $acks = fopen("php://fd/4", "rb");
            fwrite($events, "1H0000000000");
            if (fread($acks, 12) !== "1h0000000000") exit(70);
            fwrite(STDOUT, str_repeat("i", 96));
            usleep(600000);
            fwrite($events, "1B0000000001");
            if (fread($acks, 12) !== "1b0000000001") exit(71);
            fwrite(STDOUT, str_repeat("a", 96));
            fwrite($events, "1E0000000001");
            if (fread($acks, 12) !== "1e0000000001") exit(72);
            PEER;
        [$input, $client] = Talk::pair();
        $output = Talk::file();
        $run = self::supervisor()->run(command: [PHP_BINARY, '-r', $code], input: $input, output: $output, errors: Talk::file());
        fclose($client);
        rewind($output);
        self::assertSame([SupervisedEnd::Finished, 0], [$run->end, $run->exitCode]);
        self::assertSame(str_repeat('i', 96) . str_repeat('a', 96), stream_get_contents($output));
    }

    /** The same quiet server, whose client closed the input: nothing is coming, so it has to end. */
    #[Test]
    public function aQuietServerWithoutAClientHasTheTimeOfOneCall(): void
    {
        $marker = tempnam(sys_get_temp_dir(), 'mcp-end-');
        self::assertNotFalse($marker);

        try {
            $run = self::supervisor()->run(command: self::command(epochs: [[32, 32]], mode: 'quiet-idle', marker: $marker), input: Talk::file(), output: Talk::file(), errors: Talk::file());

            self::assertSame([SupervisedEnd::Time, null], [$run->end, $run->exitCode]);
        } finally {
            unlink($marker);
        }
    }

    /** The process that it leaves has the pipes of the server, and would keep them open for a minute. */
    #[Test]
    #[RequiresPhpExtension('pcntl')]
    public function whatAServerLeavesBehindEndsWithIt(): void
    {
        [$input, $client] = Talk::pair();
        $supervisor = new Supervisor(new SupervisorLimits(callMilliseconds: 5_000, memoryBytes: 268_435_456, writtenBytes: 128, processes: 1));

        $run = $supervisor->run(command: [PHP_BINARY, '-r', self::WAITS . 'if (pcntl_fork() === 0) sleep(60); exit(5);'], input: $input, output: Talk::file(), errors: Talk::file());

        self::assertSame([SupervisedEnd::Finished, 5], [$run->end, $run->exitCode]);
        fclose($client);
    }

    /** It said that it was ready, and then nobody can tell any more whether it serves a message. */
    #[Test]
    public function aServerThatLeavesItsSupervisionHasTheTimeOfOneCall(): void
    {
        [$input, $client] = Talk::pair();

        $run = self::supervisor()->run(command: ['/bin/bash', '-c', 'printf 1H0000000000 >&3; read -r -N 12 <&4; exec 3>&-; exec sleep 60'], input: $input, output: Talk::file(), errors: Talk::file());

        self::assertSame([SupervisedEnd::Time, null], [$run->end, $run->exitCode]);
        fclose($client);
    }

    /** The kernel ends it, as it does when the memory of the host is used up, and what it wrote is still in the pipe. */
    #[Test]
    #[TestWith(['STDERR', '', SupervisedEnd::Crashed])]
    #[TestWith(['STDERR', self::WAITS, SupervisedEnd::Crashed])]
    #[TestWith(['STDERR', self::SERVES, SupervisedEnd::Crashed])]
    #[TestWith(['STDOUT', '', SupervisedEnd::Crashed])]
    #[TestWith(['STDOUT', self::WAITS, SupervisedEnd::Crashed])]
    #[TestWith(['STDOUT', self::SERVES, SupervisedEnd::Crashed])]
    public function whatAServerWroteBeforeItDiedIsDelivered(string $stream, string $before, SupervisedEnd $end): void
    {
        [$output, $errors] = [Talk::file(), Talk::file()];

        $run = self::patient()->run(command: [PHP_BINARY, '-r', $before . 'fwrite(' . $stream . ', str_repeat("x", 40_000)); posix_kill(getmypid(), 9);'], input: Talk::file(), output: $output, errors: $errors);

        self::assertSame($end, $run->end);
        self::assertSame($stream === 'STDERR' ? [0, 40_000] : [40_000, 0], [ftell($output), ftell($errors)]);
    }

    /** The last lines are the ones that say what the server did when it was ended. */
    #[Test]
    public function theLogOfAServerThatIsEndedIsDelivered(): void
    {
        $errors = Talk::file();

        $run = self::patient()->run(command: [PHP_BINARY, '-r', self::SERVES . 'fwrite(STDERR, str_repeat("x", 40_000)); fwrite($events, "1B0000000001"); sleep(60);'], input: Talk::file(), output: Talk::file(), errors: $errors);

        self::assertSame([SupervisedEnd::Control, 40_000], [$run->end, ftell($errors)]);
    }

    #[Test]
    public function aLogThatNobodyReadsDoesNotHoldTheSupervisor(): void
    {
        [$errors, $peer] = self::blockedOutput();
        $began = hrtime(true);

        try {
            $run = self::patient()->run(command: [PHP_BINARY, '-r', self::SERVES . 'fwrite(STDERR, "x"); exit(255);'], input: Talk::file(), output: Talk::file(), errors: $errors);

            self::assertSame(SupervisedEnd::Crashed, $run->end);
            self::assertLessThan(3_000, intdiv(hrtime(true) - $began, 1_000_000));
        } finally {
            fclose($errors);
            fclose($peer);
        }
    }

    /** @return array{resource, resource} */
    private static function blockedOutput(): array
    {
        [$output, $peer] = Talk::pair();
        stream_set_blocking($output, false);
        $filled = 0;

        while ($filled < 4_194_304) {
            $written = @fwrite($output, str_repeat('x', 65_536));
            if ($written === false || $written === 0) {
                break;
            }
            $filled += $written;
        }

        self::assertGreaterThan(0, $filled);
        self::assertLessThan(4_194_304, $filled);

        return [$output, $peer];
    }

    /** A server with an error at its start ends like this, and so does a command that is no server of this package. */
    #[Test]
    #[TestWith(['exit(0);'])]
    #[TestWith(['exit(255);'])]
    public function aServerThatEndsBeforeItIsReadyHasCrashed(string $code): void
    {
        $run = self::supervisor()->run(command: [PHP_BINARY, '-r', $code], input: Talk::file(), output: Talk::file(), errors: Talk::file());

        self::assertSame([SupervisedEnd::Crashed, null], [$run->end, $run->exitCode]);
    }

    #[Test]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"10"); exit(0);'])]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"0"); fwrite(STDOUT,"x"); exit(0);'])]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"invalid"); exit(0);'])]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"2H0000000000"); exit(0);'])]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"1H00000000001B0000000001"); exit(0);'])]
    #[TestWith(['$s=fopen("php://fd/3","wb"); fwrite($s,"1B0000000001"); exit(0);'])]
    public function missingOrInvalidStartupFailsClosed(string $code): void
    {
        $run = self::supervisor()->run(command: [PHP_BINARY, '-r', $code], input: Talk::file(), output: Talk::file(), errors: Talk::file());
        self::assertSame([SupervisedEnd::Control, null], [$run->end, $run->exitCode]);
    }

    #[Test]
    #[TestWith(['1H0000000000'])]
    #[TestWith(['1B0000000002'])]
    #[TestWith(['1E0000000001'])]
    #[TestWith(['2B0000000001'])]
    #[TestWith(['1B000000000'])]
    #[TestWith(['1B00000000011E0000000001'])]
    public function independentlyFramedInvalidTransitionsNeverSucceed(string $record): void
    {
        $prefix = '$events = fopen("php://fd/3", "wb"); $acks = fopen("php://fd/4", "rb");'
            . 'fwrite($events, "1H0000000000"); if (fread($acks, 12) !== "1h0000000000") exit(70);';
        $code = $prefix . 'fwrite($events, ' . var_export($record, true) . '); exit(0);';
        $run = self::supervisor()->run(command: [PHP_BINARY, '-r', $code], input: Talk::file(), output: Talk::file(), errors: Talk::file());

        self::assertSame([SupervisedEnd::Control, null], [$run->end, $run->exitCode]);
    }

    /** One of the two streams is enough for bytes that nobody can tell the message of. */
    #[Test]
    #[RequiresPhpExtension('pcntl')]
    #[TestWith(['STDOUT', 'STDERR'])]
    #[TestWith(['STDERR', 'STDOUT'])]
    public function theEndCannotBeAcknowledgedWhileAnIndependentWriterSurvives(string $holds, string $closed): void
    {
        $code = <<<'PEER'
            $events = fopen("php://fd/3", "wb");
            $acks = fopen("php://fd/4", "rb");
            fwrite($events, "1H0000000000");
            if (fread($acks, 12) !== "1h0000000000") exit(70);
            fwrite($events, "1B0000000001");
            if (fread($acks, 12) !== "1b0000000001") exit(71);
            $pid = pcntl_fork();
            if ($pid < 0) exit(72);
            if ($pid === 0) {
                fclose(constant($argv[2]));
                usleep(150000);
                fwrite(constant($argv[1]), "x");
                exit(0);
            }
            fwrite(STDOUT, str_repeat("x", 128));
            fwrite($events, "1E0000000001");
            if (fread($acks, 12) === "1e0000000001") fwrite(STDERR, "wrongly acknowledged");
            pcntl_waitpid($pid, $status);
            PEER;
        $supervisor = new Supervisor(new SupervisorLimits(callMilliseconds: 800, memoryBytes: 134_217_728, writtenBytes: 128, processes: 1));
        $output = Talk::file();
        $errors = Talk::file();
        $run = $supervisor->run(command: [PHP_BINARY, '-r', $code, $holds, $closed], input: Talk::file(), output: $output, errors: $errors);

        self::assertSame([SupervisedEnd::Leftover, null], [$run->end, $run->exitCode]);
        self::assertSame(128, ftell($output));
        self::assertSame(0, ftell($errors));
    }

    /** @param list<array{int,int}> $epochs
     *  @return list<string>
     */
    private static function command(array $epochs, string $mode, string $marker): array
    {
        return [PHP_BINARY, __DIR__ . '/../../Support/epochs.php', $mode, json_encode($epochs, JSON_THROW_ON_ERROR), $marker];
    }

    private static function supervisor(): Supervisor
    {
        return new Supervisor(new SupervisorLimits(callMilliseconds: 300, memoryBytes: 134_217_728, writtenBytes: 128, processes: 0));
    }

    /** For a server that ends for another reason, and writes 40,000 bytes at most. */
    private static function patient(): Supervisor
    {
        return new Supervisor(new SupervisorLimits(callMilliseconds: 10_000, memoryBytes: 134_217_728, writtenBytes: 40_000, processes: 0));
    }
}
