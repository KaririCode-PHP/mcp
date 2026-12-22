<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Authorization\Contract\Policy;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;
use KaririCode\Mcp\Integration\Authorization\AuthorizerAuthority;
use KaririCode\Mcp\Integration\Authorization\Permission;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\InvoiceNumber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class AuthorizerAuthorityTest extends TestCase
{
    #[Test]
    public function aPolicyDecidesTheActionOfTheToolWithTheInputOfTheCall(): void
    {
        $asked = [];
        $policy = self::createStub(Policy::class);
        $policy->method('appliesTo')->willReturn(true);
        $policy->method('policyName')->willReturn('invoices');
        $policy->method('evaluate')->willReturnCallback(static function (AuthorizationContext $context) use (&$asked): AuthorizationResult {
            $input = $context->attribute(AuthorizerAuthority::INPUT);
            $asked[] = [$context->identity->subject, $context->action, $context->resource?->toString(), $input];

            return $input === null || $input instanceof InvoiceNumber && $input->id === 1 ? AuthorizationResult::granted('mine') : AuthorizationResult::denied('not mine');
        });
        $authority = new AuthorizerAuthority(
            new LayeredAuthorizer(policies: new PolicyRegistry()->withTypePolicy('invoice', $policy), audit: new LoggingBridge(info: static fn(): null => null, warning: static fn(): null => null)),
            ['find_invoice' => new Permission('invoice.read', 'invoice')],
        );

        self::assertTrue($authority->allows(Caller::of(), 'find_invoice'));
        self::assertTrue($authority->allows(Caller::of(), 'find_invoice', new InvoiceNumber(1)));
        self::assertFalse($authority->allows(Caller::of(), 'find_invoice', new InvoiceNumber(2)));
        self::assertEquals([['ana', 'invoice.read', 'invoice', null], ['ana', 'invoice.read', 'invoice', new InvoiceNumber(1)], ['ana', 'invoice.read', 'invoice', new InvoiceNumber(2)]], $asked);

        self::assertFalse($authority->allows(Caller::of(), 'open_invoice'), 'a tool that names no permission is denied');
        self::assertCount(3, $asked, 'without asking anyone');
    }
}
