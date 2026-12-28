<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core;

use KaririCode\Mcp\Contract\Authority;
use KaririCode\Mcp\Contract\EffectHandler;
use KaririCode\Mcp\Core\ChangingTool;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\BatchNumbers;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class ChangingToolDeadlineTest extends TestCase
{
    #[Test]
    public function anInvocationThatExpiresDuringTheDigestNeverEntersTheHandler(): void
    {
        $arguments = new JsonObject(['numbers' => range(1, 100_000)]);
        $handler = new /** @implements EffectHandler<BatchNumbers> */ class implements EffectHandler {
            public int $calls = 0;

            public function handle(object $input, Operation $operation): Recorded
            {
                ++$this->calls;

                return Recorded::unknown();
            }
        };
        $tool = new ChangingTool(
            info: new ToolInfo('write_batch', 'Writes a batch.'),
            input: TypedObject::of(BatchNumbers::class),
            output: TypedObject::of(Invoice::class),
            handler: $handler,
        );
        $caller = Caller::of();
        $authority = self::createStub(Authority::class);
        $authority->method('allows')->willReturn(true);
        $key = 'write-one-batch-for-ana';

        $live = $tool->serve($arguments, new Invocation($caller, Budget::of(5_000, 1_024)), $authority, $key);
        self::assertSame(CallOutcome::Unknown, $live->outcome);
        self::assertSame(1, $handler->calls);

        $expired = $tool->serve($arguments, new Invocation($caller, Budget::of(0, 1_024)), $authority, $key);
        self::assertSame(CallOutcome::Late, $expired->outcome);
        self::assertSame(1, $handler->calls);

        $budget = Budget::of(1_000, 1_024);
        $slow = self::createMock(Authority::class);
        $slow->expects(self::once())->method('allows')->willReturnCallback(static function () use ($budget): bool {
            while ($budget->milliseconds() > 20) {
                usleep(100);
            }
            self::assertFalse($budget->isOver(), 'The authority must permit this invocation before its deadline.');

            return true;
        });

        $late = $tool->serve($arguments, new Invocation($caller, $budget), $slow, $key);

        self::assertSame(CallOutcome::Late, $late->outcome);
        self::assertSame(1, $handler->calls, 'The digest must not cause an expired invocation to enter the handler.');
    }
}
