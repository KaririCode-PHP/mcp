<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use Closure;
use KaririCode\Idempotency\Contract\TransactionalStore;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\InMemoryStore;
use KaririCode\Mcp\Exception\KeyNotKeptException;
use KaririCode\Mcp\Integration\Idempotency\OnceInTransaction;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\Tests\Support\NewInvoice;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What the server cannot reach through a call: a store that is of another
 * kind, and one that loses the claim.
 */
#[Group('fail-closed')]
final class OnceInTransactionTest extends TestCase
{
    #[Test]
    public function aStoreThatCommitsByItselfIsRefused(): void
    {
        $desk = new Desk();

        $this->expectException(KeyNotKeptException::class);
        $this->expectExceptionMessage('use a transactional one');

        new OnceInTransaction($desk->openInvoice, new Idempotency(new InMemoryStore()), static fn(Closure $work): Recorded => $work());
    }

    #[Test]
    public function aClaimThatIsLostUndoesTheEffect(): void
    {
        $desk = new Desk();
        $store = self::createStub(TransactionalStore::class);
        $store->method('claim')->willReturn(null);
        $store->method('complete')->willReturn(false);
        $handler = new OnceInTransaction($desk->openInvoice, new Idempotency($store), $desk->store->transactional(...));

        try {
            $handler->handle(new NewInvoice('Bia', 2500), self::operation(Caller::of()));
            self::fail('the key was not kept');
        } catch (KeyNotKeptException $lost) {
            self::assertStringContainsString('the effect is undone', $lost->getMessage());
        }

        self::assertSame([1, 0], [$desk->openInvoice->runs, $desk->rows('invoices')]);
    }

    #[Test]
    #[TestWith(['no claim'])]
    #[TestWith(['an empty one'])]
    public function aCallerWithoutATenantHasNoKeys(string $caller): void
    {
        $desk = new Desk();
        $handler = new OnceInTransaction($desk->openInvoice, $desk->idempotency, $desk->store->transactional(...));

        try {
            $handler->handle(new NewInvoice('Bia', 2500), self::operation($caller === 'no claim' ? Caller::withoutTenant() : Caller::of('ana', '')));
            self::fail('there is no tenant');
        } catch (KeyNotKeptException $refused) {
            self::assertStringContainsString('has no text in the claim tenant_id', $refused->getMessage());
        }

        self::assertSame(0, $desk->openInvoice->runs);
    }

    /** A new version of the tool cannot read what an old one stored. */
    #[Test]
    #[TestWith(['{"id":1}'])]
    #[TestWith(['[]'])]
    #[TestWith(['not JSON'])]
    #[TestWith(['{"customer":"Bia","id":1,"id":2,"total":2500}'])]
    public function aStoredResultThatFitsNoMoreIsNotSent(string $stored): void
    {
        self::assertNull(self::operation(Caller::of())->stored($stored));
        self::assertSame('{"customer":"Bia","id":1,"total":2500}', self::operation(Caller::of())->stored('{"id":1,"customer":"Bia","total":2500}')?->json);
        self::assertNull(self::operation(Caller::of(), resultBytes: 10)->stored('{"id":1,"customer":"Bia","total":2500}'));
    }

    private static function operation(Caller $caller, int $resultBytes = 1_000): Operation
    {
        return new Operation('open_invoice', Desk::KEY, str_repeat('0', 64), new Invocation($caller, Budget::of(5_000, $resultBytes)), TypedObject::of(Invoice::class));
    }
}
