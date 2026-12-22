<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\Frame;
use KaririCode\Mcp\Core\Codec\Inbox;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InboxTest extends TestCase
{
    #[Test]
    public function linesLeaveInTheOrderTheyCame(): void
    {
        $inbox = new Inbox();
        self::assertNull($inbox->take());

        $inbox->add(new Frame('one'), 1);
        $inbox->add(new Frame('two'), null);

        self::assertSame(['one', 'two', null], [$inbox->take()?->text, $inbox->take()?->text, $inbox->take()]);
    }

    #[Test]
    public function aCancelledIdIsDroppedAndNoOtherOne(): void
    {
        $inbox = new Inbox();

        foreach ([1, '1', null, 1, 2] as $number => $id) {
            $inbox->add(new Frame("line {$number}"), $id);
        }

        $inbox->drop(1);

        self::assertSame(['line 1', 'line 2', 'line 4', null], [$inbox->take()?->text, $inbox->take()?->text, $inbox->take()?->text, $inbox->take()]);
    }

    #[Test]
    public function itIsFullAtItsNumberOfLines(): void
    {
        $inbox = new Inbox();

        for ($line = 1; $line < Inbox::MAX_LINES; ++$line) {
            $inbox->add(new Frame(''), $line);
        }

        self::assertFalse($inbox->isFull());
        $inbox->add(new Frame(''), 0);
        self::assertTrue($inbox->isFull());
        $inbox->take();
        self::assertFalse($inbox->isFull());
    }

    #[Test]
    public function itIsFullAtItsNumberOfBytes(): void
    {
        $inbox = new Inbox();
        $half = new Frame(str_repeat('x', intdiv(Inbox::MAX_BYTES, 2)));
        $less = new Frame(str_repeat('x', intdiv(Inbox::MAX_BYTES, 2) - 1));

        $inbox->add($half, 1);
        $inbox->add($less, 2);
        self::assertFalse($inbox->isFull());
        $inbox->add(new Frame('x'), 3);
        self::assertTrue($inbox->isFull());

        $inbox->take();
        self::assertFalse($inbox->isFull(), 'a line that left counts no more');
        $inbox->add($half, 4);
        self::assertTrue($inbox->isFull());
        $inbox->drop(4);
        self::assertFalse($inbox->isFull(), 'nor does one that was dropped');
        $inbox->take();
        $inbox->take();
        $inbox->take();
        $inbox->add($half, 5);
        self::assertFalse($inbox->isFull());
        $inbox->add($half, 6);
        self::assertTrue($inbox->isFull());
    }
}
