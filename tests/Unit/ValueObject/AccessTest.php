<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\InvoiceNumber;
use KaririCode\Mcp\Tests\Support\Rate;
use KaririCode\Mcp\Tests\Support\Rights;
use KaririCode\Mcp\ValueObject\Access;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class AccessTest extends TestCase
{
    /** A right that comes from a role is lost with the role, although the call began with it. */
    #[Test]
    public function theAuthorityDecidesAboutTheIdentityOfNow(): void
    {
        $rights = new Rights();
        $rights->rule = static fn(Identity $caller): bool => $caller->hasRole('clerk');
        $before = Caller::of('ana', 'acme', 'clerk');
        $now = $before;
        $access = new Access(static function () use (&$now): Caller {
            return $now;
        }, $rights, new Rate());

        self::assertTrue($access->allows($before, 'open_invoice', new InvoiceNumber(42)));

        $now = Caller::of('ana', 'acme');

        self::assertFalse($access->allows($before, 'open_invoice', new InvoiceNumber(42)));
        self::assertEquals([['open_invoice', new InvoiceNumber(42)], ['open_invoice', new InvoiceNumber(42)]], $rights->asked, 'about the same tool and input');
    }

    #[Test]
    #[DataProvider('others')]
    public function anotherCallerThanTheOneOfTheCallIsRefusedWithoutAskingTheAuthority(?Caller $now): void
    {
        $rights = new Rights();
        $access = new Access(static fn(): ?Caller => $now, $rights, new Rate());

        self::assertFalse($access->allows(Caller::of('ana', 'acme'), 'find_invoice'));
        self::assertSame([], $rights->asked);
    }

    /**
     * @return iterable<string, array{Caller|null}>
     */
    public static function others(): iterable
    {
        yield 'nobody' => [null];
        yield 'an anonymous one' => [Caller::nobody()];
        yield 'another person' => [Caller::of('bento', 'acme')];
        yield 'another tenant' => [Caller::of('ana', 'globex')];
        yield 'no tenant any more' => [Caller::withoutTenant()];
    }

    #[Test]
    public function aCallerWithoutATenantStaysTheSameCaller(): void
    {
        self::assertTrue(new Access(Caller::withoutTenant(...), new Rights(), new Rate())->allows(Caller::withoutTenant(), 'find_invoice'));
    }

    #[Test]
    public function theTenantIsInTheClaimThatTheApplicationNames(): void
    {
        $now = Caller::claiming(['org' => 'acme', 'tenant_id' => 'x']);
        $access = new Access(static fn(): Caller => $now, new Rights(), new Rate(), tenantClaim: 'org');

        self::assertTrue($access->allows(Caller::claiming(['org' => 'acme', 'tenant_id' => 'y']), 'find_invoice'));
        self::assertFalse($access->allows(Caller::claiming(['org' => 'globex', 'tenant_id' => 'x']), 'find_invoice'));
    }

    #[Test]
    #[DataProvider('claims')]
    public function aTenantIsATextOfOneTo128Characters(mixed $claim, ?string $tenant): void
    {
        self::assertSame($tenant, Access::tenantOf(Caller::claiming(['tenant_id' => $claim])));
        self::assertSame($tenant, Access::tenantOf(Caller::claiming(['org' => $claim]), 'org'));
    }

    /** Its rate, its records and the check of the same tenant would all say "no tenant". */
    #[Test]
    #[DataProvider('claims')]
    public function whoHasAClaimThatNamesNoTenantIsNobody(mixed $claim, ?string $tenant): void
    {
        $caller = Caller::claiming(['org' => $claim]);
        $rights = new Rights();
        $access = new Access(static fn(): Caller => $caller, $rights, new Rate(), tenantClaim: 'org');

        self::assertSame($claim === null || $tenant !== null ? $caller : null, $access->caller());
        self::assertSame($claim === null || $tenant !== null, $access->allows($caller, 'find_invoice'));
    }

    /**
     * @return iterable<string, array{mixed, string|null}>
     */
    public static function claims(): iterable
    {
        yield 'one character' => ['a', 'a'];
        yield '128 characters of two bytes' => [str_repeat('é', 128), str_repeat('é', 128)];
        yield 'two lines' => ["acme\nglobex", "acme\nglobex"];
        yield 'nothing' => [null, null];
        yield 'an empty text' => ['', null];
        yield '129 characters' => [str_repeat('a', 129), null];
        yield 'no UTF-8' => ["acme\xff", null];
        yield 'a number' => [42, null];
        yield 'a list' => [['acme'], null];
    }
}
