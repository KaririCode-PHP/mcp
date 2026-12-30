<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\EpochBoundary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EpochBoundaryTest extends TestCase
{
    #[Test]
    public function aPendingAcknowledgmentSurvivesPipelinedAndRepeatedRecords(): void
    {
        $boundary = new EpochBoundary();

        foreach (['1H0000000000', '1B0000000001', '1E0000000001', '1B0000000002', '1E0000000002'] as $record) {
            self::assertTrue($boundary->accept($record));
            $expected = strtolower($record);
            self::assertSame($expected, $boundary->pending());
            self::assertFalse($boundary->close());

            foreach (['1H0000000000', '1B0000000001', '1E0000000001', '1B0000000002', '1E0000000002', '1B0000000003'] as $early) {
                self::assertFalse($boundary->accept($early));
                self::assertSame($expected, $boundary->pending());
            }

            $boundary->acknowledged();
            self::assertSame('', $boundary->pending());
        }

        self::assertTrue($boundary->close());
    }

    #[Test]
    public function anAcknowledgmentWithoutAPendingRecordCannotAdvanceTheBoundary(): void
    {
        $boundary = new EpochBoundary();
        $boundary->acknowledged();
        self::assertFalse($boundary->close());
        self::assertTrue($boundary->accept('1H0000000000'));
        $boundary->acknowledged();
        self::assertTrue($boundary->accept('1B0000000001'));
        $boundary->acknowledged();
        $boundary->acknowledged();
        self::assertFalse($boundary->close());
        self::assertTrue($boundary->accept('1E0000000001'));
        $boundary->acknowledged();
        self::assertTrue($boundary->close());
        $boundary->acknowledged();
        self::assertTrue($boundary->isClosed());
    }

    #[Test]
    public function onlyAcknowledgedOrderedEpochsReachCleanClose(): void
    {
        $boundary = new EpochBoundary();
        self::assertFalse($boundary->isIdle());
        self::assertFalse($boundary->close());
        self::assertTrue($boundary->accept('1H0000000000'));
        self::assertSame('1h0000000000', $boundary->pending());
        self::assertFalse($boundary->accept('1B0000000001'));
        $boundary->acknowledged();
        self::assertTrue($boundary->isIdle());
        self::assertSame('', $boundary->pending());

        for ($epoch = 1; $epoch <= 2; ++$epoch) {
            self::assertTrue($boundary->accept(sprintf('1B%010d', $epoch)));
            self::assertSame(sprintf('1b%010d', $epoch), $boundary->pending());
            self::assertFalse($boundary->close());
            $boundary->acknowledged();
            self::assertFalse($boundary->isIdle());
            self::assertFalse($boundary->close());
            self::assertTrue($boundary->accept(sprintf('1E%010d', $epoch)));
            self::assertSame(sprintf('1e%010d', $epoch), $boundary->pending());
            self::assertFalse($boundary->close());
            $boundary->acknowledged();
            self::assertTrue($boundary->isIdle());
        }

        self::assertTrue($boundary->close());
        self::assertTrue($boundary->isClosed());
        self::assertTrue($boundary->close());
        self::assertFalse($boundary->accept('1B0000000003'));
    }

    #[Test]
    #[TestWith(['1B0000000000'])]
    #[TestWith(['1B0000000002'])]
    #[TestWith(['1E0000000001'])]
    #[TestWith(['1H0000000000'])]
    #[TestWith(['2B0000000001'])]
    #[TestWith(['1B000000000'])]
    #[TestWith(['1B0000000001x'])]
    public function idleRejectsAnInvalidTransition(string $record): void
    {
        $boundary = new EpochBoundary();
        self::assertTrue($boundary->accept('1H0000000000'));
        $boundary->acknowledged();
        self::assertFalse($boundary->accept($record));
        self::assertTrue($boundary->isIdle());
        self::assertSame('', $boundary->pending());
    }

    #[Test]
    #[TestWith(['1B0000000002'])]
    #[TestWith(['1E0000000000'])]
    #[TestWith(['1E0000000002'])]
    #[TestWith(['1H0000000000'])]
    public function activeRejectsAnInvalidTransition(string $record): void
    {
        $boundary = new EpochBoundary();
        self::assertTrue($boundary->accept('1H0000000000'));
        $boundary->acknowledged();
        self::assertTrue($boundary->accept('1B0000000001'));
        $boundary->acknowledged();
        self::assertFalse($boundary->accept($record));
        self::assertFalse($boundary->close());
    }

    #[Test]
    public function theLastEpochDrainsWithoutAllowingCounterRollover(): void
    {
        $boundary = new EpochBoundary();
        self::assertTrue($boundary->accept('1H0000000000'));
        $boundary->acknowledged();
        // Reach the wire limit without replaying ten billion requests.
        $epoch = new \ReflectionProperty(EpochBoundary::class, 'epoch');
        $epoch->setValue($boundary, 9_999_999_998);

        self::assertTrue($boundary->accept('1B9999999999'));
        self::assertSame('1b9999999999', $boundary->pending());
        $boundary->acknowledged();
        self::assertTrue($boundary->accept('1E9999999999'));
        self::assertSame('1e9999999999', $boundary->pending());
        self::assertFalse($boundary->close());
        $boundary->acknowledged();

        foreach (['1B10000000000', '1B0000000000', '1B0000000001', '1B9999999999'] as $record) {
            self::assertFalse($boundary->accept($record));
            self::assertSame('', $boundary->pending());
            self::assertTrue($boundary->isIdle());
        }

        self::assertTrue($boundary->close());
    }
}
