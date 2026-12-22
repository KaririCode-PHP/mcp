<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\Flow;
use KaririCode\Mcp\Core\Supervision\Line;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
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
        $line = new Line(new Flow($input, $stdin), new Flow($stdout, $output), new Flow($stderr, $errors), $pulse);

        fwrite($client, 'question');
        fwrite($answers, 'answer');
        fwrite($log, 'log');
        fwrite($beat, '01');
        self::moved($line);

        self::assertSame(['question', 'answer'], [fread($server, 100), fread($reader, 100)]);
        rewind($errors);
        self::assertSame('log', stream_get_contents($errors));
        self::assertSame(['01', ''], [$line->pulse(), $line->pulse()]);
        self::assertSame(9, $line->written(), 'the answer and the log, and not the question');
        $line->reset();
        self::assertSame(0, $line->written());

        fclose($client);
        self::moved($line);
        self::assertSame('', fread($server, 1), 'the end of the input reaches the server');
        self::assertTrue(feof($server));
        self::assertFalse($line->isBroken());

        fwrite($answers, 'last words');
        fclose($answers);
        fclose($log);
        $line->drain(1_000);
        self::assertSame('last words', fread($reader, 100));

        fclose($reader);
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
        $line->drain(5_000);
        self::assertLessThan(1_000, intdiv(hrtime(true) - $began, 1_000_000), 'and nothing is waited for');
    }

    #[Test]
    public function theLastBytesAreNotWaitedForForEver(): void
    {
        [$line, $answers] = self::quiet();
        $began = hrtime(true);

        $line->drain(50);

        self::assertGreaterThanOrEqual(50, intdiv(hrtime(true) - $began, 1_000_000));
        self::assertTrue(is_resource($answers));
    }

    /**
     * @return array{Line, resource, resource}
     */
    private static function quiet(): array
    {
        [$output, $reader] = Talk::pair();
        [$stdout, $answers] = Talk::pair();
        [$pulse] = [$ours] = Talk::pair();

        return [new Line(new Flow(Talk::file(), Talk::file()), new Flow($stdout, $output), new Flow(Talk::file(), Talk::file()), $ours), $answers, $reader];
    }

    private static function moved(Line $line): void
    {
        for ($turn = 0; $turn < 4; ++$turn) {
            $line->move(1_000);
        }
    }
}
