<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration\Codec;

use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\Inbox;
use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Scripted;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StdioServerTest extends TestCase
{
    #[Test]
    public function answersLeaveInTheOrderOfTheMessages(): void
    {
        $lines = self::echoes()->lines(implode("\n", [self::work(1), 'not JSON', self::work(2), '', self::work(3)]) . "\n");

        self::assertSame([1, null, 2, 3], array_map(self::id(...), $lines));
    }

    #[Test]
    public function aRequestThatIsCancelledBehindItIsNotServed(): void
    {
        $tools = new Scripted(static fn(): JsonObject => Scripted::text('done'));
        $lines = new Talk($tools)->lines(implode("\n", [self::work(1), self::work(2), self::cancel('1'), self::cancel('2'), self::work(3)]) . "\n");

        self::assertSame([3], array_map(self::id(...), $lines));
        self::assertSame(1, $tools->calls);
    }

    /** @param string $params what is not a cancellation of request 1 */
    #[Test]
    #[TestWith(['{"requestId":1.0}'])]
    #[TestWith(['{"requestId":"1"}'])]
    #[TestWith(['{"requestId":1,"reason":7}'])]
    #[TestWith(['{"reason":"no id"}'])]
    #[TestWith(['{"requestId":2}'])]
    public function anotherNotificationCancelsNothing(string $params): void
    {
        $lines = self::echoes()->lines(self::work(1) . "\n" . '{"jsonrpc":"2.0","method":"notifications/cancelled","params":' . $params . "}\n");

        self::assertSame([1], array_map(self::id(...), $lines));
    }

    #[Test]
    public function aToolSeesTheCancellationAndItsAnswerDoesNotLeave(): void
    {
        [$client, $server] = Talk::pair();
        $output = Talk::file();
        fwrite($client, self::work(1) . "\n");
        $seen = [];
        $talk = new Talk(new Scripted(static function (Call $call) use ($client, &$seen): JsonObject {
            if ($seen !== []) {
                return Scripted::text('the next one');
            }

            $seen[] = $call->isCancelled();
            fwrite($client, self::cancel('1') . "\n" . self::work(2) . "\n");
            $seen[] = $call->isCancelled();
            $call->progress(1, 2);
            stream_socket_shutdown($client, STREAM_SHUT_WR);

            return Scripted::text('too late');
        }));
        $talk->over($server, $output)->run($talk->healthy);
        rewind($output);

        self::assertSame([false, true], $seen);
        self::assertSame([2], array_map(self::id(...), explode("\n", trim((string) stream_get_contents($output)))));
    }

    #[Test]
    public function progressLeavesOnlyForWhoAskedForIt(): void
    {
        $talk = new Talk(new Scripted(static function (Call $call): JsonObject {
            $call->progress(1, 3);

            return Scripted::text('done');
        }));

        self::assertSame(
            ['{"jsonrpc":"2.0","method":"notifications/progress","params":{"progressToken":"t","progress":1,"total":3}}'],
            array_slice($talk->lines(self::work(1, ',"progressToken":"t"') . "\n"), 0, 1),
        );
        self::assertCount(1, $talk->lines(self::work(1) . "\n"));
    }

    /** "The progress value MUST increase with each notification." */
    #[Test]
    public function aReportThatIsNotPastTheLastOneDoesNotLeave(): void
    {
        $talk = new Talk(new Scripted(static function (Call $call): JsonObject {
            foreach ([5, 3, 5, -1, 6] as $done) {
                $call->progress($done, 10);
            }

            return Scripted::text('done');
        }));

        self::assertSame(
            ['"progress":5,"total":10', '"progress":6,"total":10'],
            self::reports($talk->lines(self::work(1, ',"progressToken":"t"') . "\n")),
        );
    }

    /** "Progress notifications MUST stop after completion", and only tokens of active requests are used. */
    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function aCallThatEndedReportsNothingAndIsCancelledForWhoKeptIt(bool $fails): void
    {
        $kept = null;
        $seen = [];
        $talk = new Talk(new Scripted(static function (Call $call) use (&$kept, &$seen, $fails): JsonObject {
            if ($kept instanceof Call) {
                $kept->progress(9, 10);
                $seen = ['kept' => $kept->isCancelled(), 'now' => $call->isCancelled()];

                return Scripted::text('done');
            }

            $kept = $call;
            $call->progress(1, 10);

            return $fails ? throw new RuntimeException('The first call fails.') : Scripted::text('done');
        }));

        $lines = $talk->lines(self::work(1, ',"progressToken":"t"') . "\n" . self::work(2, ',"progressToken":"u"') . "\n");

        self::assertSame(['"progress":1,"total":10'], self::reports($lines));
        self::assertSame([null, 1, 2], array_map(self::id(...), $lines));
        self::assertSame(['kept' => true, 'now' => false], $seen);
    }

    #[Test]
    public function aClientThatReadsNothingIsGivenUp(): void
    {
        [$client, $server] = Talk::pair();
        $talk = new Talk(new Scripted(static fn(): JsonObject => Scripted::text(str_repeat('x', 2_000_000))));
        $input = Talk::file();
        fwrite($input, self::work(1) . "\n" . self::work(2) . "\n");
        rewind($input);
        $began = hrtime(true);

        $talk->over($input, $server, writeMilliseconds: 200)->run($talk->healthy);

        $milliseconds = intdiv(hrtime(true) - $began, 1_000_000);
        self::assertGreaterThanOrEqual(200, $milliseconds);
        self::assertLessThan(5_000, $milliseconds);
        self::assertSame(['MCP client gone'], array_column($talk->log->all, 'message'));
        self::assertGreaterThan(0, strlen(Talk::readExpected($client, 8_192)), 'what fitted was written');
    }

    /** One limit for all that it does not read: each report would wait for the same client again. */
    #[Test]
    public function aToolLearnsThatItsClientWasGivenUp(): void
    {
        [$client, $server] = Talk::pair();
        $seen = [];
        $talk = new Talk(new Scripted(static function (Call $call) use (&$seen): JsonObject {
            $reports = 0;

            while ($reports < 40 && !$call->isCancelled()) {
                $call->progress(++$reports, 40);
            }

            $seen = [$reports < 40, $call->isCancelled()];

            return Scripted::text('done');
        }));
        $input = Talk::file();
        fwrite($input, self::work(1, ',"progressToken":"' . str_repeat('t', 50_000) . '"') . "\n" . self::work(2) . "\n");
        rewind($input);
        $began = hrtime(true);

        $talk->over($input, $server, writeMilliseconds: 200)->run($talk->healthy);

        self::assertSame([true, true], $seen);
        self::assertLessThan(5_000, intdiv(hrtime(true) - $began, 1_000_000));
        self::assertSame(['MCP client gone'], array_column($talk->log->all, 'message'));
        self::assertGreaterThan(0, strlen(Talk::readExpected($client, 8_192)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLineThatIsTooLongIsDroppedAndTheNextOneIsServed(): void
    {
        $talk = new Talk(new Scripted(static fn(): JsonObject => Scripted::text('done')), bytes: 1_000);

        $lines = $talk->lines(str_repeat('x', 200_000) . "\n" . self::work(2) . "\n");

        self::assertStringContainsString('at most 1000 bytes', $lines[0]);
        self::assertSame([null, 2], array_map(self::id(...), $lines));
        self::assertSame([['code' => -32_600, 'reason' => 'Invalid Request: a message has at most 1000 bytes.', 'trace' => null]], $talk->log->of('MCP message refused'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMessageWithTooManyNamesIsNotRead(): void
    {
        $names = implode(',', array_map(static fn(int $number): string => "\"n{$number}\" : 1", range(1, 101)));
        $lines = self::echoes()->lines('{"id":1,' . $names . "}\n" . self::work(2, ',"text":"' . str_repeat(': ', 200) . '\\"a\\":"') . "\n");

        self::assertStringContainsString('at most 100 names', $lines[0]);
        self::assertSame([null, 2], array_map(self::id(...), $lines), 'colons inside a text are not names');
    }

    #[Test]
    public function whatFailsIsLoggedWithoutItsMessage(): void
    {
        $talk = new Talk(new Scripted(static fn(): never => throw new RuntimeException('password=hunter2')));

        $lines = $talk->lines(self::work(1) . "\n");

        self::assertStringContainsString('-32603', $lines[0]);
        self::assertStringNotContainsString('hunter2', $lines[0] . $talk->log->text());
        self::assertSame(RuntimeException::class, $talk->log->all[0]['context']['exception'] ?? null);
        self::assertMatchesRegularExpression('/\AStdioServerTest\.php:\d+\z/', self::text($talk->log->all[0]['context']['at'] ?? null));
        self::assertSame(['rule' => null, 'trace' => null], array_diff_key($talk->log->all[0]['context'], ['exception' => true, 'at' => true]));
    }

    /** A transaction that stayed open, or a database that is gone: the next message would find the same. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['a no'])]
    #[TestWith(['a check that fails'])]
    public function aServerThatCannotServeAnotherMessageAnswersAndEnds(string $check): void
    {
        $tools = new Scripted(static fn(): JsonObject => Scripted::text('done'));
        $talk = new Talk($tools, healthy: static fn(): bool => $check === 'a no' ? false : throw new RuntimeException('password=hunter2'));

        $lines = $talk->lines(self::work(1) . "\n" . self::work(2) . "\n");

        self::assertSame([1], array_map(self::id(...), $lines));
        self::assertStringContainsString('-32603', $lines[0], 'what the tool said may be undone with its connection');
        self::assertSame(1, $tools->calls);
        self::assertSame(['MCP server ended'], array_column($talk->log->all, 'message'));
        self::assertSame($check === 'a no' ? null : RuntimeException::class, $talk->log->all[0]['context']['exception'] ?? null);
        self::assertStringNotContainsString('hunter2', $talk->log->text());
    }

    #[Test]
    public function itIsAskedAfterEachRequest(): void
    {
        $asked = 0;
        $talk = new Talk(new Scripted(static fn(): JsonObject => Scripted::text('done')), healthy: static function () use (&$asked): bool {
            return ++$asked < 3;
        });

        $lines = $talk->lines("not JSON\n" . Desk::request('server/discover') . "\n" . self::work(2) . "\n" . self::work(3) . "\n" . self::work(4) . "\n");

        self::assertSame([null, 1, 2, 3], array_map(self::id(...), $lines));
        self::assertSame(3, $asked);
    }

    /** The client no longer waits for that answer, and what is wrong is as wrong as before. */
    #[Test]
    public function itEndsForACallThatWasCancelledToo(): void
    {
        [$client, $server] = Talk::pair();
        $output = Talk::file();
        fwrite($client, self::work(1) . "\n");
        $tools = new Scripted(static function (Call $call) use ($client): JsonObject {
            fwrite($client, self::cancel('1') . "\n" . self::work(2) . "\n");
            stream_socket_shutdown($client, STREAM_SHUT_WR);

            return Scripted::text($call->isCancelled() ? 'cancelled' : 'done');
        });
        $talk = new Talk($tools, healthy: static fn(): bool => false);

        $talk->over($server, $output)->run($talk->healthy);
        rewind($output);

        self::assertSame('', stream_get_contents($output));
        self::assertSame(1, $tools->calls);
        self::assertSame(['MCP server ended'], array_column($talk->log->all, 'message'));
    }

    #[Test]
    public function anAnswerThatJsonCannotCarryBecomesAnInternalError(): void
    {
        $talk = new Talk(new Scripted(static fn(): JsonObject => Scripted::text("Jos\xE9")));

        self::assertStringContainsString('"id":1,"error":{"code":-32603', $talk->lines(self::work(1) . "\n")[0]);
        self::assertSame(['MCP answer not sent'], array_column($talk->log->all, 'message'));
    }

    #[Test]
    public function manyLinesThatWaitAreReportedOnce(): void
    {
        $talk = self::echoes();
        $lines = $talk->lines(implode("\n", array_map(static fn(int $id): string => self::work($id), range(1, Inbox::MAX_LINES + 50))) . "\n");

        self::assertSame(range(1, Inbox::MAX_LINES + 50), array_map(self::id(...), $lines), 'what was read ahead comes before what is still in the pipe');
        self::assertSame(['MCP lines waiting'], array_column($talk->log->all, 'message'));
    }

    /** It reads no further than the limit, whether a line has an answer or not. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith([''])]
    #[TestWith(['{"jsonrpc":"2.0","method":"notifications/progress","params":{}}'])]
    #[TestWith(['{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":7}}'])]
    #[TestWith(['{"jsonrpc":"2.0","id":7,"result":{}}'])]
    public function linesWithoutAnAnswerCountToo(string $line): void
    {
        $seen = [];
        $talk = new Talk(new Scripted(static function (Call $call) use (&$seen): JsonObject {
            $seen[] = $call->isCancelled();

            return Scripted::text('done');
        }));

        $lines = $talk->lines(self::work(1) . "\n" . str_repeat("{$line}\n", Inbox::MAX_LINES) . self::cancel('1') . "\n" . self::work(2) . "\n");

        self::assertSame([false, false], $seen, 'the cancellation is behind the lines that are read ahead');
        self::assertSame([1, 2], array_map(self::id(...), $lines));
        self::assertSame(['MCP lines waiting'], array_column($talk->log->all, 'message'));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension("pcntl")]
    public function thePulseSaysWhenAMessageIsServed(): void
    {
        [$input, $output] = [Talk::file(), Talk::file()];
        [$events, $server] = Talk::pair();
        [$acks, $host] = Talk::pair();
        fwrite($input, self::work(1) . "\n" . self::work(2) . "\n");
        rewind($input);

        $child = pcntl_fork();
        self::assertGreaterThanOrEqual(0, $child);

        if ($child === 0) {
            fclose($server);
            fclose($acks);
            foreach (['1H0000000000', '1B0000000001', '1E0000000001', '1B0000000002', '1E0000000002'] as $record) {
                if (fread($events, 12) !== $record) {
                    exit(2);
                }
                fwrite($host, strtolower($record));
            }
            exit(0);
        }

        fclose($events);
        fclose($host);
        try {
            $talk = self::echoes();
            $talk->over($input, $output)->run($talk->healthy, new Pulse(stream: $server, ack: $acks));
        } finally {
            fclose($server);
            fclose($acks);
            $status = 0;
            pcntl_waitpid($child, $status);
        }

        self::assertIsInt($status);
        self::assertSame(0, pcntl_wexitstatus($status));
        rewind($output);
        self::assertSame(2, substr_count((string) stream_get_contents($output), '"id":'));
    }

    private static function echoes(): Talk
    {
        return new Talk(new Scripted(static fn(): JsonObject => Scripted::text('done')));
    }

    private static function work(int $id, string $meta = ''): string
    {
        return Desk::request('tools/call', '"name":"work"', meta: $meta, id: $id);
    }

    private static function cancel(string $id): string
    {
        return '{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":' . $id . '}}';
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string> what the notifications of progress say
     */
    private static function reports(array $lines): array
    {
        $reports = array_filter($lines, static fn(string $line): bool => str_contains($line, '"notifications/progress"'));

        return array_values(array_map(static fn(string $line): string => rtrim(substr($line, (int) strpos($line, '"progress":')), '}'), $reports));
    }

    private static function id(string $line): mixed
    {
        $message = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

        return is_array($message) ? $message['id'] ?? null : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
