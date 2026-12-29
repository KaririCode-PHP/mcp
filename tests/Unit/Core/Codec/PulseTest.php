<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Exception\SupervisionException;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PulseTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv(Pulse::VARIABLE);
        putenv(Pulse::ACK);
        putenv(Pulse::LIMIT);
    }

    #[Test]
    public function withoutASupervisorTheCodecFixtureSaysNothing(): void
    {
        $pulse = Pulse::toSupervisor();
        $pulse->idle();
        $pulse->busy();
        $pulse->idle();

        self::assertFalse($pulse->isWatched());
    }

    #[Test]
    #[TestWith(['stderr'])]
    #[TestWith(['-1'])]
    #[TestWith([''])]
    #[TestWith(['99999'])]
    #[TestWith(['2'])]
    #[TestWith(['3'])]
    public function anAdvertisedButIncompatibleSupervisorIsRefused(string $value): void
    {
        putenv(Pulse::VARIABLE . '=' . $value);
        $this->expectException(SupervisionException::class);
        Pulse::toSupervisor();
    }

    #[Test]
    #[TestWith([Pulse::ACK . '=4'])]
    #[TestWith([Pulse::LIMIT . '=100'])]
    public function partialAdvertisementIsNotAnUnsupervisedFixture(string $assignment): void
    {
        putenv($assignment);
        $this->expectException(SupervisionException::class);
        Pulse::toSupervisor();
    }

    #[Test]
    public function busyBeforeHelloIsRefusedWithoutSendingAnEvent(): void
    {
        [$sent, $events] = Talk::pair();
        [$ack, $answers] = Talk::pair();
        stream_set_blocking($sent, false);
        $pulse = new Pulse(stream: $events, ack: $ack, milliseconds: 50);
        try {
            $pulse->busy();
            self::fail('Uninitialized epoch accepted.');
        } catch (SupervisionException) {
            self::assertSame('', fread($sent, 12));
        }
        fclose($answers);
    }

    #[Test]
    public function repeatedIdleEmitsNothingAndTheNextEpochAdvances(): void
    {
        [$sent, $events] = Talk::pair();
        [$ack, $answers] = Talk::pair();
        $pulse = new Pulse(stream: $events, ack: $ack, milliseconds: 100);
        fwrite($answers, '1h0000000000');
        $pulse->idle();
        self::assertSame('1H0000000000', Talk::readExpected($sent, 12));
        foreach (['0000000001', '0000000002'] as $epoch) {
            $pulse->idle();
            fwrite($answers, '1b' . $epoch);
            $pulse->busy();
            self::assertSame('1B' . $epoch, Talk::readExpected($sent, 12));
            fwrite($answers, '1e' . $epoch);
            $pulse->idle();
            self::assertSame('1E' . $epoch, Talk::readExpected($sent, 12));
        }
    }

    #[Test]
    public function helloRequiresItsOwnAcknowledgement(): void
    {
        [$sent, $events] = Talk::pair();
        [$ack, $answers] = Talk::pair();
        fwrite($answers, '1h0000000000');
        $pulse = new Pulse(stream: $events, ack: $ack, milliseconds: 100);
        $pulse->idle();

        self::assertTrue($pulse->isWatched());
        self::assertSame('1H0000000000', Talk::readExpected($sent, 12));

        fwrite($answers, '1b0000000001');
        $pulse->busy();
        self::assertSame('1B0000000001', Talk::readExpected($sent, 12));

        fwrite($answers, '1e0000000001');
        $pulse->idle();
        self::assertSame('1E0000000001', Talk::readExpected($sent, 12));
    }

    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['1b0000000000'])]
    #[TestWith(['2h0000000000'])]
    #[TestWith(['1h0000000001'])]
    #[TestWith(['1h0000000000x'])]
    #[TestWith(['1h00000'])]
    #[TestWith([''])]
    public function untrustedOrMissingAcknowledgementStopsTheServer(string $record): void
    {
        [$sent, $events] = Talk::pair();
        [$ack, $answers] = Talk::pair();
        fwrite($answers, $record);
        $pulse = new Pulse(stream: $events, ack: $ack, milliseconds: 50);

        $this->expectException(SupervisionException::class);
        $pulse->idle();
    }
}
