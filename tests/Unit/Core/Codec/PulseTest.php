<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PulseTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv(Pulse::VARIABLE);
    }

    #[Test]
    public function aSupervisorThatReadsNothingHoldsNobody(): void
    {
        [$supervisor, $server] = Talk::pair();
        $pulse = new Pulse($server);

        for ($beat = 0; $beat < 200_000; ++$beat) {
            $pulse->busy();
        }

        $pulse->idle();

        self::assertTrue($pulse->isWatched());
        self::assertStringStartsWith('111', (string) fread($supervisor, 1_000));
    }

    #[Test]
    public function withoutASupervisorItSaysNothing(): void
    {
        $pulse = Pulse::toSupervisor();
        $pulse->busy();

        self::assertFalse($pulse->isWatched());
    }

    #[Test]
    #[TestWith(['stderr'])]
    #[TestWith(['-1'])]
    #[TestWith([''])]
    #[TestWith(['99999'])]
    public function aVariableThatNamesNoDescriptorIsNoSupervisor(string $value): void
    {
        putenv(Pulse::VARIABLE . '=' . $value);

        self::assertFalse(Pulse::toSupervisor()->isWatched());
    }

    #[Test]
    public function theVariableNamesTheDescriptor(): void
    {
        putenv(Pulse::VARIABLE . '=2');

        self::assertTrue(Pulse::toSupervisor()->isWatched());
    }
}
