<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core;

use KaririCode\Mcp\Contract\EffectHandler;
use KaririCode\Mcp\Core\ChangingTool;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\Tests\Support\InvoiceNumber;
use KaririCode\Mcp\Tests\Support\Rights;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What a tool with an effect decides before its handler.
 */
#[Group('fail-closed')]
final class ChangingToolTest extends TestCase
{
    private Rights $rights;

    /** @var list<Operation> what entered the handler */
    private array $operations = [];

    protected function setUp(): void
    {
        $this->rights = new Rights();
    }

    #[Test]
    public function theHandlerGetsAnOperationThatIsDecidedAnewEachTimeItIsAsked(): void
    {
        $result = $this->call(milliseconds: 5_000);

        self::assertSame(CallOutcome::Unknown, $result->outcome, 'what the handler found under the key');
        self::assertCount(1, $this->operations);
        self::assertNull($this->operations[0]->refusal());

        $this->rights->revoke('open_invoice');

        self::assertSame(CallOutcome::NotAllowed, $this->operations[0]->refusal()?->outcome);
        self::assertEquals([['open_invoice', new InvoiceNumber(42)], ['open_invoice', new InvoiceNumber(42)], ['open_invoice', new InvoiceNumber(42)]], $this->rights->asked);
    }

    #[Test]
    public function aLateCallEntersNoHandlerAndAsksNoAuthority(): void
    {
        self::assertSame(CallOutcome::Late, $this->call(milliseconds: 0)->outcome);
        self::assertSame([[], []], [$this->operations, $this->rights->asked]);
    }

    #[Test]
    public function aDecisionThatTakesTheRestOfTheTimeEntersNoHandler(): void
    {
        $this->rights->takes = 350;

        self::assertSame(CallOutcome::Late, $this->call(milliseconds: 300)->outcome);
        self::assertSame([], $this->operations);
        self::assertCount(1, $this->rights->asked);
    }

    #[Test]
    public function aCallWithoutTheRightEntersNoHandler(): void
    {
        $this->rights->revoke('open_invoice');

        self::assertSame(CallOutcome::NotAllowed, $this->call(milliseconds: 5_000)->outcome);
        self::assertSame([], $this->operations);
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['fifteen-letters'])]
    #[TestWith(['a space in the key'])]
    public function aCallWithoutAKeyThatFitsIsRefusedBeforeAnythingIsAsked(?string $key): void
    {
        $result = $this->call(milliseconds: 5_000, key: $key);

        self::assertSame(CallOutcome::InvalidArguments, $result->outcome);
        self::assertEquals(CallResult::refused(CallOutcome::InvalidArguments, 'The idempotency key is not a text of 16 to 255 letters, digits, "-", ".", "_" or "~".'), $result);
        self::assertSame([[], []], [$this->operations, $this->rights->asked]);
    }

    private function call(int $milliseconds, ?string $key = 'open-invoice-42-for-ana'): CallResult
    {
        $handler = self::createStub(EffectHandler::class);
        $handler->method('handle')->willReturnCallback(function (object $input, Operation $operation): Recorded {
            $this->operations[] = $operation;

            return Recorded::unknown();
        });
        $tool = new ChangingTool(new ToolInfo('open_invoice', 'Opens an invoice.'), TypedObject::of(InvoiceNumber::class), TypedObject::of(Invoice::class), $handler);

        return $tool->serve(new JsonObject(['id' => 42]), new Invocation(Caller::of(), Budget::of($milliseconds, 1_024)), $this->rights, $key);
    }
}
