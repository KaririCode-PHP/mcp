<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\ControlPipe;
use KaririCode\Mcp\Core\Supervision\Flow;
use KaririCode\Mcp\Core\Supervision\Line;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LineTest extends TestCase
{
    #[Test]
    public function theThreeStreamsAndThePulseAreMovedTogether(): void
    {
        [$client, $input] = Talk::pair();
        [$output, $reader] = Talk::pair();
        [$pulse, $beat] = Talk::pair();
        [$stdin, $server] = Talk::pair();
        [$stdout, $answers] = Talk::pair();
        [$stderr, $log] = Talk::pair();
        $errors = Talk::file();
        $line = new Line(input: new Flow($input, $stdin), output: new Flow($stdout, $output), errors: new Flow($stderr, $errors), control: new ControlPipe($pulse, Talk::file()));

        fwrite($client, 'question');
        fwrite($answers, 'answer');
        fwrite($log, 'log');
        fwrite($beat, '1H0000000000');
        self::moved($line);

        self::assertSame(['question', 'answer'], [Talk::readExpected($server, 100), Talk::readExpected($reader, 100)]);
        rewind($errors);
        self::assertSame('log', stream_get_contents($errors));
        self::assertSame(['1H0000000000', null], [$line->control()->take(), $line->control()->take()]);
        self::assertSame(9, $line->written(), 'the answer and the log, and not the question');
        $line->reset();
        self::assertSame(0, $line->written());

        fclose($client);
        self::moved($line);
        self::assertSame('', Talk::readExpected($server, 1), 'the end of the input reaches the server');
        self::assertTrue(feof($server));
        self::assertFalse($line->isBroken());

        fwrite($answers, 'last words');
        fclose($answers);
        fclose($log);
        self::moved($line);
        self::assertSame('last words', Talk::readExpected($reader, 100));

        fclose($reader);
    }

    #[Test]
    public function pendingOutputIsSeparateFromPendingClientInput(): void
    {
        [$client, $input] = Talk::pair();
        [$stdin, $server] = Talk::pair();
        [$stdout, $answers] = Talk::pair();
        [$stderr, $log] = Talk::pair();
        [$pulse, $beat] = Talk::pair();
        $line = new Line(input: new Flow($input, $stdin), output: new Flow($stdout, Talk::file()), errors: new Flow($stderr, Talk::file()), control: new ControlPipe($pulse, Talk::file()));

        self::assertTrue(is_resource($server));
        self::assertTrue(is_resource($beat));
        self::assertFalse($line->hasPendingOutput());
        fwrite($client, 'request');
        $line->move(1_000);
        self::assertFalse($line->hasPendingOutput());

        foreach ([$answers, $log] as $source) {
            fwrite($source, 'response');
            $line->move(1_000);
            self::assertTrue($line->hasPendingOutput());
            self::moved($line);
            self::assertFalse($line->hasPendingOutput());
        }
    }

    #[Test]
    public function aClientThatIsGoneBreaksIt(): void
    {
        [$line, $answers, $reader] = self::quiet();
        fclose($reader);
        fwrite($answers, 'anyone?');

        self::moved($line);

        self::assertTrue($line->isBroken());
        $began = hrtime(true);
        self::moved($line);
        self::assertLessThan(1_000, intdiv(hrtime(true) - $began, 1_000_000), 'and nothing is waited for');
    }

    #[Test]
    public function theLastBytesAreNotWaitedForForEver(): void
    {
        [$line, $answers] = self::quiet();
        $began = hrtime(true);

        $line->move(50_000);

        self::assertLessThan(100, intdiv(hrtime(true) - $began, 1_000_000));
        self::assertFalse($line->isOver());
        self::assertTrue(is_resource($answers));
    }

    /** A client that sees the end asks again. What the server did until then is only in the log. */
    #[Test]
    #[TestWith([SupervisedEnd::Crashed, 20_000])]
    #[TestWith([SupervisedEnd::Time, 0])]
    #[TestWith([SupervisedEnd::Leftover, 0])]
    #[TestWith([SupervisedEnd::Control, 0])]
    public function theLogGetsTheRestAndTheClientOnlyOfAServerThatEndedByItself(SupervisedEnd $end, int $answered): void
    {
        self::assertSame([$answered, 20_000], self::finished(end: $end, bytes: 20_000, limit: 40_000));
    }

    #[Test]
    #[TestWith([8_192, 8_192, 8_192])]
    #[TestWith([8_192, 8_191, 0])]
    #[TestWith([20_000, 10_000, 8_192])]
    public function nothingOverTheLimitIsDelivered(int $bytes, int $limit, int $delivered): void
    {
        self::assertSame([0, $delivered], self::finished(end: SupervisedEnd::Memory, bytes: $bytes, limit: $limit));
    }

    /**
     * A process that is not found can still hold the streams of the server, so
     * they are not at their end.
     *
     * @return array{int|false, int|false} what the client and the log got, when the server wrote so many bytes for each
     */
    private static function finished(SupervisedEnd $end, int $bytes, int $limit): array
    {
        [$client, $log] = [Talk::file(), Talk::file()];
        [[$stdout, $answers], [$stderr, $records]] = [Talk::pair(), Talk::pair()];
        fwrite($answers, str_repeat('a', $bytes));
        fwrite($records, str_repeat('r', $bytes));

        new Line(input: new Flow(Talk::file(), Talk::file()), output: new Flow($stdout, $client), errors: new Flow($stderr, $log), control: new ControlPipe(Talk::file(), Talk::file()))->finish($end, $limit);

        return [ftell($client), ftell($log)];
    }

    /**
     * @return array{Line, resource, resource}
     */
    private static function quiet(): array
    {
        [$output, $reader] = Talk::pair();
        [$stdout, $answers] = Talk::pair();
        [$pulse] = [$ours] = Talk::pair();

        return [new Line(input: new Flow(Talk::file(), Talk::file()), output: new Flow($stdout, $output), errors: new Flow(Talk::file(), Talk::file()), control: new ControlPipe($ours, Talk::file())), $answers, $reader];
    }

    private static function moved(Line $line): void
    {
        for ($turn = 0; $turn < 4; ++$turn) {
            $line->move(1_000);
            $line->flush();
        }
    }
}
