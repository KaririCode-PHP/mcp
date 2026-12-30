<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\Flow;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FlowTest extends TestCase
{
    #[Test]
    public function itHoldsOneReadAndNoMore(): void
    {
        [$from, $to] = [Talk::file(), Talk::file()];
        fwrite($from, str_repeat('x', 5_000));
        rewind($from);
        $flow = new Flow($from, $to);

        self::assertSame([$from, null], [$flow->source(), $flow->sink()]);
        $flow->read();
        self::assertSame([null, $to], [$flow->source(), $flow->sink()], 'nothing else is read while something waits');

        $flow->write();
        self::assertSame(4_096, ftell($to));
        self::assertSame([null, $to], [$flow->source(), $flow->sink()]);
        $flow->write();
        self::assertSame(5_000, ftell($to));
        self::assertSame([$from, null], [$flow->source(), $flow->sink()]);
        self::assertFalse($flow->isOver());

        $flow->read();
        self::assertTrue($flow->isOver());
        self::assertSame([null, null], [$flow->source(), $flow->sink()]);
        self::assertSame(5_000, $flow->bytes());

        $flow->reset();
        self::assertSame(0, $flow->bytes());
        self::assertFalse($flow->isBroken());
        $flow->close();
        self::assertFalse(is_resource($to));
    }

    /** A full pipe takes nothing for a while, and its reader is still there. */
    #[Test]
    public function aReaderThatTakesNothingDoesNotBreakIt(): void
    {
        [$client, $server] = Talk::pair();
        $from = Talk::file();
        fwrite($from, 'text');
        rewind($from);
        $flow = new Flow($from, $server);
        $flow->read();

        do {
            $taken = @fwrite($server, str_repeat('x', 65_536));
        } while (is_int($taken) && $taken > 0);

        $flow->write();
        self::assertFalse($flow->isBroken());
        self::assertSame($server, $flow->sink(), 'the text still waits');

        while (!in_array(needle: fread($client, 65_536), haystack: ['', false], strict: true)) {
            stream_set_blocking($client, false);
        }

        $flow->write();
        self::assertNull($flow->sink());
        self::assertSame('text', fread($client, 65_536));
    }

    #[Test]
    public function aReaderThatIsGoneBreaksIt(): void
    {
        [$client, $server] = Talk::pair();
        fclose($client);
        $from = Talk::file();
        fwrite($from, 'text');
        rewind($from);
        $flow = new Flow($from, $server);
        $flow->read();

        self::assertFalse($flow->isBroken());
        $flow->write();
        self::assertTrue($flow->isBroken());
        self::assertNull($flow->sink());
    }

    /** What nohup gives a program in the place of a terminal is open for writing only. */
    #[Test]
    #[TestWith(['/dev/null', 'w'])]
    #[TestWith([__DIR__, 'r'])]
    public function aStreamThatCannotBeReadHasEnded(string $path, string $mode): void
    {
        $from = fopen($path, $mode);
        self::assertNotFalse($from);
        $flow = new Flow($from, Talk::file());
        self::assertSame($from, $flow->source());

        $flow->read();

        self::assertNull($flow->source());
        self::assertTrue($flow->isOver());
        self::assertTrue($flow->isBroken());
        self::assertSame(0, $flow->bytes());
    }
}
