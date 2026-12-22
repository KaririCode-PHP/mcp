<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Mcp\Contract\Channel;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\Invocation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InvocationTest extends TestCase
{
    #[Test]
    public function aHandlerCanBeTestedWithoutAClient(): void
    {
        $invocation = new Invocation(Caller::of(), Budget::of(milliseconds: 1_000, resultBytes: 1_000));

        $invocation->progress(1, 2);

        self::assertFalse($invocation->isCancelled());
        self::assertSame('ana', $invocation->caller->subject);
    }

    #[Test]
    public function theClientIsBehindTheChannel(): void
    {
        $channel = $this->createMock(Channel::class);
        $channel->expects(self::once())->method('progress')->with(1, 2);
        $channel->method('isCancelled')->willReturn(true);
        $invocation = new Invocation(Caller::of(), Budget::of(milliseconds: 1_000, resultBytes: 1_000), $channel);

        $invocation->progress(1, 2);

        self::assertTrue($invocation->isCancelled());
    }
}
