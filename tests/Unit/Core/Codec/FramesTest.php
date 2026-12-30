<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\Frame;
use KaririCode\Mcp\Core\Codec\Frames;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FramesTest extends TestCase
{
    #[Test]
    public function fragmentedOversizeLineIsReportedOnceAndResynchronizes(): void
    {
        [$client, $server] = Talk::pair();
        $frames = new Frames(input: $server, output: $server, limit: 4);
        fwrite($client, "ok\n1234");
        self::assertSame('ok', $frames->poll()?->text);
        self::assertNull($frames->poll());
        fwrite($client, '5');
        $refused = $frames->poll();
        self::assertNotNull($refused);
        self::assertNull($refused->text);
        fwrite($client, 'more');
        self::assertNull($frames->poll());
        fwrite($client, "end\n\n1234\nxy");
        fclose($client);
        self::assertSame('', $frames->wait()?->text);
        self::assertSame('1234', $frames->wait()?->text);
        self::assertSame('xy', $frames->wait()?->text);
        self::assertNull($frames->wait());
        fclose($server);
    }

    #[Test]
    #[Group('fail-closed')]
    public function eofDuringDiscardNeverYieldsATruncatedSecondFrame(): void
    {
        [$client, $server] = Talk::pair();
        $frames = new Frames(input: $server, output: $server, limit: 3);
        fwrite($client, 'four');
        $refused = $frames->poll();
        self::assertNotNull($refused);
        self::assertNull($refused->text);
        fwrite($client, 'xy');
        fclose($client);
        self::assertNull($frames->wait());
        self::assertNull($frames->poll());
        fclose($server);
    }

    /** What nohup gives a program in the place of a terminal is open for writing only. */
    #[Test]
    #[TestWith(['/dev/null', 'w'])]
    #[TestWith([__DIR__, 'r'])]
    public function anInputThatCannotBeReadHasEnded(string $path, string $mode): void
    {
        $input = fopen($path, $mode);
        self::assertNotFalse($input);
        $frames = new Frames($input, Talk::file());

        self::assertNull($frames->poll());
        self::assertNull($frames->wait());
    }

    #[Test]
    public function aLineMayArriveInPiecesAndManyAtOnce(): void
    {
        [$client, $server] = Talk::pair();
        $frames = new Frames($server, $server);

        self::assertNull($frames->poll());
        fwrite($client, 'on');
        self::assertNull($frames->poll());
        fwrite($client, "e\ntwo\nthr");

        self::assertSame('one', $frames->poll()?->text);
        self::assertSame('two', $frames->poll()?->text);
        self::assertNull($frames->poll());

        fwrite($client, 'ee');
        fclose($client);

        self::assertSame('three', $frames->wait()?->text, 'the last line needs no break');
        self::assertNull($frames->wait());
        self::assertNull($frames->poll());
    }

    #[Test]
    public function aLineHasTheBytesOfTheLimitAndNotOneMore(): void
    {
        [$client, $server] = Talk::pair();
        $frames = new Frames($server, $server, limit: 5);
        fwrite($client, "12345\n123456\n" . str_repeat('x', 20_000) . "\n12345");
        fclose($client);

        $texts = [];

        while (($frame = $frames->wait()) !== null) {
            $texts[] = $frame->text;
        }

        self::assertSame(['12345', null, null, '12345'], $texts);
        self::assertSame([5, 0], [new Frame('12345')->bytes(), new Frame(null)->bytes()]);
    }

    #[Test]
    public function aLineIsWrittenWhole(): void
    {
        [$reader, $output] = Talk::pair();
        $text = str_repeat('0123456789', 2_000);
        // A mutant that does not advance its cursor must meet real backpressure
        // instead of writing unlimited bytes to a temporary file.
        $frames = new Frames(Talk::file(), $output, writeMilliseconds: 150);

        self::assertTrue($frames->write($text));
        self::assertTrue($frames->write('next'));

        fclose($output);
        self::assertSame("{$text}\nnext\n", stream_get_contents($reader));

        $file = Talk::file();
        self::assertTrue(new Frames(Talk::file(), $file)->write('file'));
        rewind($file);
        self::assertSame("file\n", stream_get_contents($file));
    }

    #[Test]
    public function aReaderThatIsGoneIsNoticed(): void
    {
        [$client, $server] = Talk::pair();
        $frames = new Frames(Talk::file(), $server);
        fclose($client);

        self::assertFalse($frames->write('anyone?'));
    }

    #[Test]
    public function aReaderThatTakesNothingIsWaitedForAsLongAsTheLimitSays(): void
    {
        [, $server] = [$client, $server] = Talk::pair();
        $frames = new Frames(Talk::file(), $server, writeMilliseconds: 150);
        $began = hrtime(true);

        self::assertFalse($frames->write(str_repeat('x', 5_000_000)));

        $milliseconds = intdiv(hrtime(true) - $began, 1_000_000);
        self::assertGreaterThanOrEqual(150, $milliseconds);
        self::assertLessThan(1_000, $milliseconds);
        self::assertSame('x', Talk::readExpected($client, 1));
    }

    /** It takes 4 KiB every 50 ms. If each piece had the time of the limit, the answer would hold the server for 1.5 s. */
    #[Test]
    #[Group('fail-closed')]
    public function aReaderThatTakesALittleNowAndThenHasOneTimeForAll(): void
    {
        $reader = proc_open([PHP_BINARY, '-r', 'stream_set_read_buffer(STDIN, 0); while (fread(STDIN, 4_096) !== "") { usleep(50_000); }'], [['pipe', 'r']], $pipes);
        self::assertIsResource($reader);
        $began = hrtime(true);

        self::assertFalse(new Frames(Talk::file(), $pipes[0], writeMilliseconds: 300)->write(str_repeat('x', 65_536 + 30 * 4_096)));

        $milliseconds = intdiv(hrtime(true) - $began, 1_000_000);
        proc_terminate($reader);
        fclose($pipes[0]);
        proc_close($reader);
        self::assertGreaterThanOrEqual(300, $milliseconds);
        self::assertLessThan(1_000, $milliseconds);
    }
}
