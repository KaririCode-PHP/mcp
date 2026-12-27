<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\ControlPipe;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ControlPipeTest extends TestCase
{
    #[Test]
    public function oneExtraByteSuspendsReadingUntilTheInvalidRecordIsTaken(): void
    {
        [$reader, $writer] = Talk::pair();
        $control = new ControlPipe($reader, Talk::file());
        fwrite($writer, '1H0000000000x');
        $control->read();
        self::assertNull($control->source());
        $control->read();
        self::assertSame('1H0000000000x', $control->take());
        self::assertSame($reader, $control->source());
        self::assertNull($control->take());
        self::assertFalse($control->broken());
    }

    #[Test]
    public function aPartialRecordIsNotAcknowledgedUntilComplete(): void
    {
        [$reader, $writer] = Talk::pair();
        [$ack, $peer] = Talk::pair();
        $control = new ControlPipe($reader, $ack);
        fwrite($writer, '1H00');
        $control->read();
        self::assertNull($control->take());
        self::assertSame($reader, $control->source());
        fwrite($writer, '00000000');
        $control->read();
        self::assertSame('1H0000000000', $control->take());
        self::assertTrue($control->acknowledge('1h0000000000'));
        self::assertSame('1h0000000000', Talk::readExpected($peer, 12));
        fclose($writer);
        $control->read();
        self::assertTrue($control->closed());
        self::assertNull($control->source());
        self::assertNull($control->take());
        self::assertFalse($control->broken());
    }

    #[Test]
    public function aSecondRecordBeforeAcknowledgementIsRejected(): void
    {
        [$reader, $writer] = Talk::pair();
        $control = new ControlPipe($reader, Talk::file());
        fwrite($writer, '1H0000000000');
        $control->read();
        self::assertSame('1H0000000000', $control->take());
        fwrite($writer, '1B0000000001');
        self::assertFalse($control->acknowledge('1h0000000000'));
    }

    #[Test]
    public function truncatedEofIsExposedAsAnInvalidRecord(): void
    {
        [$reader, $writer] = Talk::pair();
        $control = new ControlPipe($reader, Talk::file());
        fwrite($writer, '1H');
        fclose($writer);
        $control->read();
        $control->read();
        self::assertTrue($control->closed());
        self::assertSame('1H', $control->take());
        self::assertFalse($control->acknowledge('1h0000000000'));
    }
}
