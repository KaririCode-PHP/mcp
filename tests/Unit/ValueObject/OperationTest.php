<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use Closure;
use KaririCode\Mcp\Contract\Channel;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Operation;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class OperationTest extends TestCase
{
    private bool $cancelled = false;

    private int $asked = 0;

    #[Test]
    public function anOperationWithNothingAgainstItIsNotRefused(): void
    {
        self::assertNull($this->operation(static fn(): bool => true)->refusal());
        self::assertSame(1, $this->asked);
    }

    #[Test]
    public function theAuthorityIsAskedAnewEachTime(): void
    {
        $allowed = true;
        $operation = $this->operation(static function () use (&$allowed): bool {
            return $allowed;
        });
        self::assertNull($operation->refusal());

        $allowed = false;

        self::assertSame(CallOutcome::NotAllowed, $operation->refusal()?->outcome);
        self::assertSame(2, $this->asked);
    }

    #[Test]
    public function aCancelledCallIsRefusedWithoutAskingTheAuthority(): void
    {
        $this->cancelled = true;

        self::assertSame(CallOutcome::Cancelled, $this->operation(static fn(): bool => true)->refusal()?->outcome);
        self::assertSame(0, $this->asked);
    }

    #[Test]
    public function aLateCallIsRefusedBeforeAnythingElseIsAsked(): void
    {
        $this->cancelled = true;

        self::assertSame(CallOutcome::Late, $this->operation(static fn(): bool => false, milliseconds: 0)->refusal()?->outcome);
        self::assertSame(0, $this->asked);
    }

    #[Test]
    public function aYesThatComesAfterTheDeadlineIsLate(): void
    {
        $operation = $this->operation(static function (): bool {
            usleep(350_000);

            return true;
        }, milliseconds: 300);

        self::assertSame(CallOutcome::Late, $operation->refusal()?->outcome);
        self::assertSame(1, $this->asked);
    }

    /**
     * @param Closure(): bool $allowed
     */
    private function operation(Closure $allowed, int $milliseconds = 5_000): Operation
    {
        $channel = self::createStub(Channel::class);
        $channel->method('isCancelled')->willReturnCallback(fn(): bool => $this->cancelled);

        return new Operation(
            tool: 'open_invoice',
            key: 'open-invoice-42-for-ana',
            digest: hash('sha256', '42'),
            invocation: new Invocation(Caller::of(), Budget::of($milliseconds, 1_024), $channel),
            output: TypedObject::of(Invoice::class),
            allowed: function () use ($allowed): bool {
                ++$this->asked;

                return $allowed();
            },
        );
    }
}
