<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Exception\Failure;
use KaririCode\Idempotency\Exception\StoreUnavailableException;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\Tests\Support\InvoiceMissing;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Serializer\ValueObject\JsonObject;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A call without a server, as an application makes it that runs the model
 * itself: the tool is found in the registry and served there.
 */
final class InProcessCallTest extends TestCase
{
    private const array ARGUMENTS = ['customer' => 'Bia', 'total' => 2500];

    #[Test]
    public function aCallAnswersWithTheCheckedResultAndWithWhatAClientWouldRead(): void
    {
        $desk = new Desk();

        $opened = self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);
        $found = self::serve($desk, 'find_invoice', ['id' => 1], null);

        self::assertSame([CallOutcome::Answered, CallOutcome::Answered], [$opened->outcome, $found->outcome]);
        self::assertSame('{"customer":"Bia","id":1,"total":2500}', $opened->result?->json);
        self::assertSame($opened->result->json, $found->result?->json);
        self::assertSame($opened->result->value, $opened->members->members['structuredContent']);
        self::assertFalse($opened->members->members['isError']);
        self::assertFalse($found->replayed);
    }

    #[Test]
    public function aRepeatedCallSaysThatItsResultWasKept(): void
    {
        $desk = new Desk();

        $first = self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);
        $second = self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame([false, true], [$first->replayed, $second->replayed]);
        self::assertSame($first->result?->json, $second->result?->json);
        self::assertSame(1, $desk->openInvoice->runs);
    }

    /** Without the check they would all be one operation, under the empty key. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['short'])]
    #[TestWith(['open an invoice for bia'])]
    public function aToolWithAnEffectRunsNothingWithoutAKeyThatFits(?string $key): void
    {
        $desk = new Desk();

        $refused = self::serve($desk, 'open_invoice', self::ARGUMENTS, $key);

        self::assertSame(CallOutcome::InvalidArguments, $refused->outcome);
        self::assertNull($refused->result);
        self::assertSame([0, 0], [$desk->openInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(CallOutcome::Answered, self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY)->outcome);
    }

    /** One application can offer its tools in both ways. */
    #[Test]
    public function aKeyIsOfOneOperationWhetherAServerOrTheApplicationMakesTheCall(): void
    {
        $desk = new Desk();
        $desk->call('open_invoice', '{"total":2500,"customer":"Bia"}', Desk::KEY);

        $again = self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertTrue($again->replayed);
        self::assertSame(CallOutcome::Conflict, self::serve($desk, 'open_invoice', ['customer' => 'Bia', 'total' => 1], Desk::KEY)->outcome);
        self::assertSame(1, $desk->openInvoice->runs);
    }

    #[Test]
    #[Group('fail-closed')]
    public function whoIsSomebodyElseWhenTheClaimReturnedRunsNothing(): void
    {
        $desk = new Desk();
        $desk->claims->meanwhile = static function () use ($desk): void {
            $desk->caller = Caller::of('bento');
        };

        self::assertSame(CallOutcome::NotAllowed, self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY)->outcome);
        self::assertSame([0, 0], [$desk->openInvoice->runs, $desk->rows('idempotency_keys')]);
    }

    /** The effect would commit with that transaction, or be undone by it after the answer. */
    #[Test]
    #[Group('fail-closed')]
    public function aCallInsideATransactionOfTheApplicationRunsNothing(): void
    {
        $desk = new Desk();
        $desk->pdo->beginTransaction();

        try {
            self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);
            self::fail('The call ran in the transaction of the application.');
        } catch (StoreUnavailableException) {
            self::assertTrue($desk->pdo->inTransaction(), 'which stays as it was');
        }

        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->rows('invoices'), $desk->rows('idempotency_keys')]);
    }

    /** A server would show its clientMessage() to the client. Here the application decides what a model reads. */
    #[Test]
    public function aRefusalOfTheHandlerReachesTheApplicationAsItIsAndUndoesTheEffect(): void
    {
        $desk = new Desk();
        $desk->openInvoice->after = static fn(Invoice $invoice): never => throw new InvoiceMissing();

        try {
            self::serve($desk, 'open_invoice', self::ARGUMENTS, Desk::KEY);
            self::fail('The refusal did not arrive.');
        } catch (InvoiceMissing $missing) {
            self::assertSame('There is no such invoice.', $missing->clientMessage());
            self::assertSame('There is no such invoice.', Failure::of($missing)->message);
        }

        self::assertSame([0, 0], [$desk->rows('invoices'), $desk->rows('idempotency_keys')]);
        self::assertFalse($desk->pdo->inTransaction());
    }

    /**
     * @param array<string, int|string> $arguments
     */
    private static function serve(Desk $desk, string $name, array $arguments, ?string $key): CallResult
    {
        $access = $desk->access();
        $caller = $access->caller();
        $tool = $desk->tools()->find($name);

        return $caller !== null && $tool instanceof Tool
            ? $tool->serve(arguments: new JsonObject($arguments), invocation: new Invocation($caller, Budget::of(milliseconds: 5_000, resultBytes: 65_536)), authority: $access, key: $key)
            : throw new LogicException('Nobody, or no such tool.');
    }
}
