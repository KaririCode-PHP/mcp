<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Mcp\Tests\Support\Desk;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What the slice has to refuse, over the whole server. Each test looks at what
 * did not happen too: no handler, no key, no row.
 */
#[Group('fail-closed')]
final class FailClosedTest extends TestCase
{
    /** NEG-03, for a tool that declares no tenant: none does. */
    #[Test]
    #[TestWith(['{"customer":"Bia","total":2500,"tenant_id":"globex"}'])]
    #[TestWith(['{"customer":"Bia","total":2500,"lines":[{"text":"rent","tenant_id":"globex"}]}'])]
    public function anArgumentThatNamesATenantStopsBeforeAnythingIsTouched(string $arguments): void
    {
        $desk = new Desk();

        $answer = $desk->call('open_invoice', $arguments, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertStringContainsString('not declared', $answer->text());
        self::assertStringNotContainsString('tenant_id', $answer->text());
        self::assertSame([], $desk->rights->inputs());
        self::assertUntouched($desk);
    }

    /** NEG-03, for a tool that declares one: the authority compares it with the caller. */
    #[Test]
    public function aTenantInTheArgumentsGivesNoRight(): void
    {
        $desk = new Desk();

        self::assertTrue($desk->call('tenant_report', '{"tenant":"globex"}')->isRefusal());
        self::assertSame(0, $desk->writeReport->runs);
        self::assertTrue($desk->call('tenant_report', '{"tenant":"acme"}')->isAnswer());
        self::assertSame(1, $desk->writeReport->runs);
        self::assertSame(['not_allowed', 'answered'], $desk->log->outcomes());
    }

    /** NEG-04. */
    #[Test]
    public function aKeyOfAnotherRequestIsAConflictAndRunsNothing(): void
    {
        $desk = new Desk();

        self::assertTrue($desk->call('open_invoice', '{"customer":"Bia","total":2500}', Desk::KEY)->isAnswer());

        $answer = $desk->call('open_invoice', '{"customer":"Bia","total":2600}', Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame('conflict', $answer->state());
        self::assertSame(1, $desk->openInvoice->runs);
        self::assertSame(1, $desk->rows('invoices'));
    }

    /** NEG-08, a value of another type. */
    #[Test]
    #[TestWith(['{"customer":"Bia","total":"2500"}', 'total is not an integer'])]
    #[TestWith(['{"customer":"Bia","total":2500.5}', 'total is not an integer'])]
    #[TestWith(['{"customer":"Bia","total":true}', 'total is not an integer'])]
    #[TestWith(['{"customer":123,"total":2500}', 'customer is not a string'])]
    #[TestWith(['{"customer":"Bia","total":2500,"lines":[{"text":"rent","quantity":"2"}]}', 'quantity is not an integer'])]
    public function aValueIsNotTurnedIntoAnotherType(string $arguments, string $rule): void
    {
        $desk = new Desk();

        $answer = $desk->call('open_invoice', $arguments, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertStringContainsString($rule, $answer->text());
        self::assertUntouched($desk);
    }

    /** NEG-08, a name that is there twice. */
    #[Test]
    public function aRepeatedNameIsNotResolved(): void
    {
        $desk = new Desk();

        $answer = $desk->call('open_invoice', '{"customer":"Bia","total":1,"total":2500}', Desk::KEY);

        self::assertSame(-32_600, $answer->error());
        self::assertUntouched($desk);
    }

    /** NEG-09: the client is gone in the middle of a message, wherever that is. */
    #[Test]
    public function argumentsThatWereCutEnterNoHandler(): void
    {
        $desk = new Desk();
        $line = Desk::line('open_invoice', '{"customer":"Bia","total":2500}', Desk::KEY);

        for ($bytes = 1; $bytes < strlen($line); ++$bytes) {
            $answers = $desk->hear(substr($line, 0, $bytes));

            self::assertCount(1, $answers);
            self::assertSame(-32_700, $answers[0]->error(), "after {$bytes} bytes");
        }

        self::assertUntouched($desk);
        self::assertTrue($desk->hear($line)[0]->isAnswer(), 'the whole message runs');
    }

    private static function assertUntouched(Desk $desk): void
    {
        self::assertSame(0, $desk->openInvoice->runs);
        self::assertSame(0, $desk->rows('invoices'));
        self::assertSame(0, $desk->rows('idempotency_keys'));
    }
}
