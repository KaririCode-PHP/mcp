<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use Closure;
use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\RuntimeException as ServerFault;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\RequestDigest;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\Exception\McpCode;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\FindInvoice;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\Tests\Support\InvoiceMissing;
use KaririCode\Mcp\Tests\Support\InvoiceNumber;
use KaririCode\Mcp\Tests\Support\Rate;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A call from the message of the client to the row in the database, over the
 * whole server.
 */
final class ToolCallTest extends TestCase
{
    private const string ARGUMENTS = '{"customer":"Bia","total":2500}';

    private const string TRACE = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01';

    #[Test]
    public function aCallAnswersWithItsResultAsAValueAndAsText(): void
    {
        $desk = new Desk();

        $opened = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame(['customer' => 'Bia', 'id' => 1, 'total' => 2500], $opened->at('result', 'structuredContent'));
        self::assertSame([['text' => '{"customer":"Bia","id":1,"total":2500}', 'type' => 'text']], $opened->at('result', 'content'));
        self::assertTrue($opened->isAnswer());
        self::assertNull($opened->state());
        self::assertSame(['name' => 'invoices', 'version' => '1.0.0'], $opened->at('result', '_meta', 'io.modelcontextprotocol/serverInfo'));
        self::assertSame($opened->at('result', 'structuredContent'), $desk->call('find_invoice', '{"id":1}')->at('result', 'structuredContent'));
        self::assertSame(['answered', 'answered'], $desk->log->outcomes());
    }

    #[Test]
    public function discoverySaysWhatThereIsAndNothingElse(): void
    {
        self::assertEquals(
            ['tools' => [], 'extensions' => ['org.kariricode/idempotency' => []]],
            new Desk()->say(Desk::request('server/discover'))->at('result', 'capabilities'),
        );
    }

    /** With a right that is taken away in between. */
    #[Test]
    #[Group('fail-closed')]
    public function theListHasOnlyWhatTheCallerMayCallNow(): void
    {
        $desk = new Desk();
        self::assertSame(['find_invoice', 'open_invoice', 'tenant_report'], self::names($desk));

        $desk->rights->revoke('open_invoice');

        self::assertSame(['find_invoice', 'tenant_report'], self::names($desk));
        self::assertIsList($desk->say(Desk::request('tools/list'))->at('result', 'tools'), 'without a hole where the hidden one was');
        self::assertSame('private', $desk->say(Desk::request('tools/list'))->at('result', 'cacheScope'));
        self::assertSame(0, $desk->say(Desk::request('tools/list'))->at('result', 'ttlMs'));
        self::assertSame([], $desk->rights->inputs(), 'the list asks about the tools alone');
    }

    #[Test]
    public function aDefinitionHasBothSchemasClosed(): void
    {
        $tools = new Desk()->say(Desk::request('tools/list'))->at('result', 'tools');
        $open = is_array($tools) ? $tools[1] : null;

        self::assertSame('Opens an invoice.', is_array($open) ? $open['description'] : null);
        self::assertSame(
            '{"additionalProperties":false,"properties":{"customer":{"description":"Who pays.","maxLength":80,"minLength":1,"type":"string"},"lines":{"items":{"additionalProperties":false,"properties":{"quantity":{"maximum":9007199254740991,"minimum":1,"type":"integer"},"text":{"maxLength":80,"minLength":1,"type":"string"}},"required":["text"],"type":"object"},"type":"array"},"total":{"description":"In cents.","maximum":9007199254740991,"minimum":1,"type":"integer"}},"required":["customer","total"],"type":"object"}',
            is_array($open) ? self::canonical($open['inputSchema']) : null,
        );
        self::assertSame(
            '{"additionalProperties":false,"properties":{"customer":{"type":"string"},"id":{"maximum":9007199254740991,"minimum":-9007199254740991,"type":"integer"},"total":{"maximum":9007199254740991,"minimum":1,"type":"integer"}},"required":["id","customer","total"],"type":"object"}',
            is_array($open) ? self::canonical($open['outputSchema']) : null,
        );
        self::assertSame([['readOnlyHint' => true], ['readOnlyHint' => false], ['readOnlyHint' => true]], is_array($tools) ? array_column($tools, 'annotations') : null);
    }

    /** A tool that is hidden and a tool that does not exist read alike, whatever else is wrong with the call. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith([null])]
    #[TestWith([Desk::KEY])]
    public function aHiddenToolAnswersLikeAnUnknownOne(?string $key): void
    {
        $desk = new Desk();
        $desk->rights->revoke('open_invoice');

        $hidden = $desk->call('open_invoice', '{"wrong":true}', $key);
        $unknown = $desk->call('no_such_tool', '{"wrong":true}', $key);

        self::assertSame(-32_602, $hidden->error());
        self::assertSame($unknown->message, $hidden->message);
        self::assertSame(0, $desk->openInvoice->runs);
        self::assertSame(['not_allowed', 'unknown_tool'], $desk->log->outcomes(), 'the log tells them apart');
        self::assertStringNotContainsString('no_such_tool', $desk->log->text(), 'without the name that the client made up');
    }

    /** The right is taken away between the call and its repetition. */
    #[Test]
    #[Group('fail-closed')]
    public function aRepeatedCallIsDecidedAgainBeforeTheStoredResultIsRead(): void
    {
        $desk = new Desk();
        $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);
        self::assertCount(2, $desk->rights->inputs(), 'before the claim and after it');

        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
        self::assertCount(4, $desk->rights->inputs(), 'the repeated call was decided too');

        $desk->rights->revoke('open_invoice');

        self::assertSame(-32_602, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());
        self::assertSame(1, $desk->openInvoice->runs);
    }

    /**
     * In one process: over stdio a server lives as long as its client, so who
     * calls is found again for each message.
     */
    #[Test]
    #[Group('fail-closed')]
    public function whoLostTheAccessWhileTheServerRunsGetsNothingMore(): void
    {
        $desk = new Desk();
        $desk->afterCommit = static function () use ($desk): void {
            $desk->caller = Caller::nobody();
        };
        $call = Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY) . "\n";

        $answers = $desk->hear($call . $call . Desk::request('tools/list') . "\n");

        self::assertSame([null, -32_602, null], array_map(static fn(Answer $answer): ?int => $answer->error(), $answers));
        self::assertSame([], $answers[2]->at('result', 'tools'));
        self::assertSame([1, 1], [$desk->openInvoice->runs, $desk->rows('invoices')]);
    }

    /** A host that cannot tell who calls says nothing of it, and the next message asks again. */
    #[Test]
    #[Group('fail-closed')]
    public function aCallerThatCannotBeFoundGetsNothing(): void
    {
        $desk = new Desk();
        $desk->identity = static fn(): never => throw new RuntimeException('password=hunter2');

        foreach ([Desk::request('tools/list'), Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY)] as $message) {
            self::assertSame(-32_603, $desk->say($message)->error());
        }

        self::assertSame([0, 0], [$desk->openInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertStringNotContainsString('hunter2', $desk->log->text());

        $desk->identity = null;
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
    }

    /** The one that the authority allowed is the one whose rate is counted, whose key is used and whom the log names. */
    #[Test]
    #[Group('fail-closed')]
    public function aCallHasOneCaller(): void
    {
        $desk = new Desk();
        $asked = 0;
        $desk->identity = static function () use (&$asked): Caller {
            // Somebody asks whether there is such a tool, and somebody else makes the call.
            return ++$asked === 1 ? Caller::of('bento', 'globex') : Caller::of();
        };

        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());

        self::assertSame(['bento', 'ana', 'ana', 'ana'], $desk->rights->callers, 'whether there is such a tool, then the call: its tool, its input, and its input after the claim');
        self::assertSame(4, $asked, 'and the host is asked as often');
        self::assertSame(['mcp:["acme","ana"]' => 1], $desk->rate->used);
        self::assertSame(['ana', 'ana'], array_column([...$desk->log->of('MCP tool call started'), ...$desk->log->of('MCP tool call')], 'caller'));
        self::assertSame(1, $desk->rows("invoices WHERE tenant = 'acme'"));

        $desk->rights->callers = [];
        $desk->identity = static function () use (&$asked): Caller {
            return Caller::of('caller ' . ++$asked);
        };
        $desk->say(Desk::request('tools/list'));
        self::assertSame(['caller 5', 'caller 5', 'caller 5'], $desk->rights->callers, 'and a list has one too');
    }

    /** Nobody finishes the call of another person, for a tool that reads as for one with an effect. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['open_invoice', self::ARGUMENTS])]
    #[TestWith(['find_invoice', '{"id":1}'])]
    public function aCallerThatChangesDuringTheCallIsRefused(string $tool, string $arguments): void
    {
        $desk = new Desk();
        $asked = 0;
        $desk->identity = static function () use (&$asked): Caller {
            return ++$asked < 3 ? Caller::of() : Caller::of('bento');
        };

        $answer = $desk->call($tool, $arguments, Desk::KEY);

        self::assertSame('The caller may not make this call.', $answer->text());
        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->findInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(['ana', 'ana'], $desk->rights->callers, 'the authority is not asked about the other person');
        self::assertSame(['not_allowed'], $desk->log->outcomes());
    }

    /** The right is taken away after the tool was found and before its handler starts. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['open_invoice', self::ARGUMENTS, 2])]
    #[TestWith(['find_invoice', '{"id":1}', 2])]
    public function theLastDecisionIsTheOneOverTheInput(string $tool, string $arguments, int $yes): void
    {
        $desk = new Desk();
        $desk->rights->yes = $yes;

        $answer = $desk->call($tool, $arguments, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame('The caller may not make this call.', $answer->text());
        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->findInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(['not_allowed'], $desk->log->outcomes());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aToolThatIsLostBeforeItIsServedIsUnknown(): void
    {
        $desk = new Desk();
        $desk->rights->yes = 1;

        self::assertSame(-32_602, $desk->call('find_invoice', '{"id":1}')->error());
        self::assertSame(0, $desk->findInvoice->runs);
        self::assertSame(['not_allowed'], $desk->log->outcomes());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAuthorityThatFailsDenies(): void
    {
        $desk = new Desk();
        $desk->rights->broken = true;

        self::assertSame(-32_603, $desk->say(Desk::request('tools/list'))->error());
        self::assertSame(-32_603, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());
        self::assertSame(0, $desk->openInvoice->runs);
        self::assertStringNotContainsString('hunter2', $desk->log->text());
    }

    /** Whatever text it has: it can be of the account that the rules looked up, and no tool said it. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['open_invoice', self::ARGUMENTS])]
    #[TestWith(['find_invoice', '{"id":1}'])]
    public function aFailureOfTheRulesIsNoRefusalOfTheTool(string $tool, string $arguments): void
    {
        $desk = new Desk();
        $desk->rights->fault = new InvoiceMissing();

        $answer = $desk->call($tool, $arguments, Desk::KEY);

        self::assertSame([-32_603, 'Internal error.'], [$answer->error(), $answer->at('error', 'message')]);
        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->findInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(['failed'], $desk->log->outcomes());
        self::assertSame([InvoiceMissing::class], array_column($desk->log->of('MCP request failed'), 'exception'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function withoutAnIdentityThereIsNoTool(): void
    {
        $nobody = new Desk(Caller::nobody());
        $empty = new Desk();
        $empty->caller = null;

        foreach ([$nobody, $empty] as $desk) {
            self::assertSame([], self::names($desk));
            self::assertSame(-32_602, $desk->call('find_invoice', '{"id":1}')->error());
            self::assertSame([], $desk->rights->asked);
            self::assertSame(['not_allowed'], $desk->log->outcomes());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aToolWithAnEffectNeedsTheExtensionAndAKey(): void
    {
        $desk = new Desk();

        $silent = $desk->call('open_invoice', self::ARGUMENTS);
        self::assertSame(-32_021, $silent->error());
        self::assertSame(['extensions' => ['org.kariricode/idempotency' => []]], $silent->at('error', 'data', 'requiredCapabilities'));

        foreach (['', 'short', str_repeat('k', 15), str_repeat('k', 256), 'with a space inside it', "7c1f1b1e-6a0e-4f0b-9b57\n"] as $key) {
            $answer = $desk->call('open_invoice', self::ARGUMENTS, $key);

            self::assertSame(-32_602, $answer->error(), json_encode($key, JSON_THROW_ON_ERROR));
            self::assertSame('Invalid params: _meta.org.kariricode/idempotencyKey is not a text of 16 to 255 letters, digits, "-", ".", "_" or "~".', $answer->at('error', 'message'));
        }

        self::assertSame(0, $desk->openInvoice->runs);
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, str_repeat('k', 16))->isAnswer());
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, str_repeat('k', 255))->isAnswer());
        self::assertTrue($desk->call('find_invoice', '{"id":1}')->isAnswer(), 'a tool that reads needs neither');
    }

    /** The result expires and the operation does not. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['P2D'])]
    #[TestWith(['P10Y'])]
    public function anExpiredResultNeverRunsTheEffectAgain(string $later): void
    {
        $desk = new Desk();
        $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);
        $desk->clock->pass($later);
        $desk->store->eraseExpiredResults();

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame('already_ran', $answer->state());
        self::assertStringContainsString('already ran', $answer->text());
        self::assertSame(['name' => 'invoices', 'version' => '1.0.0'], $answer->at('result', '_meta', 'io.modelcontextprotocol/serverInfo'), 'beside the state');
        self::assertSame(1, $desk->openInvoice->runs);
        self::assertSame('conflict', $desk->call('open_invoice', '{"customer":"Bia","total":1}', Desk::KEY)->state(), 'and the key is still the one of that request');
    }

    /** A key that was claimed and has no result, before and after its lock ends. */
    #[Test]
    #[Group('fail-closed')]
    public function anUnknownOperationRunsNothingUntilItIsReconciled(): void
    {
        $desk = new Desk();
        [$key, $scope] = [new IdempotencyKey(Desk::KEY), CanonicalJson::of(['acme', 'ana'])];
        $digest = RequestDigest::of('open_invoice', self::object(self::ARGUMENTS));
        $desk->store->transactional(static fn(): object => $desk->idempotency->begin($key, $digest, $scope));

        foreach (['PT0S', 'PT2M', 'P400D'] as $later) {
            $desk->clock->pass($later);
            $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

            self::assertTrue($answer->isRefusal());
            self::assertSame('unknown', $answer->state());
            self::assertSame(0, $desk->openInvoice->runs);
        }

        $claim = $desk->idempotency->recover($key, $digest, $scope);
        self::assertNotNull($claim);
        self::assertTrue($desk->idempotency->complete($claim, '{"customer":"Bia","id":42,"total":2500}'));

        self::assertSame(42, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->at('result', 'structuredContent', 'id'));
        self::assertSame(0, $desk->openInvoice->runs);
    }

    #[Test]
    public function aKeyIsOfOneCallerOfOneTenant(): void
    {
        $desk = new Desk();
        $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        foreach ([Caller::of('ana', 'globex'), Caller::of('bento', 'acme')] as $runs => $caller) {
            $desk->caller = $caller;

            self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
            self::assertSame($runs + 2, $desk->openInvoice->runs, 'the key of another caller is not found');
        }

        $desk->caller = Caller::withoutTenant();
        self::assertSame(-32_603, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());
        self::assertSame(3, $desk->openInvoice->runs);
    }

    /** The same request, however it is written: RFC 8785. */
    #[Test]
    #[TestWith(['{"total":2500,"customer":"Bia"}'])]
    #[TestWith(['{ "customer" : "B\u0069a", "total" : 2500.0 }'])]
    #[TestWith(['{"customer":"Bia","total":25e2}'])]
    public function theWayARequestIsWrittenDoesNotChangeIt(string $arguments): void
    {
        $desk = new Desk();
        $first = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame($first->message, $desk->call('open_invoice', $arguments, Desk::KEY)->message);
        self::assertSame(1, $desk->openInvoice->runs);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResultThatDoesNotFitUndoesTheEffect(): void
    {
        $desk = new Desk();
        $desk->openInvoice->after = static fn(Invoice $invoice): Invoice => new Invoice(id: $invoice->id, customer: $invoice->customer, total: 0);

        self::assertSame(-32_603, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());
        self::assertSame([1, 0, 0], [$desk->openInvoice->runs, $desk->rows('invoices'), $desk->rows('idempotency_keys')]);
        self::assertSame([InvalidResultException::class], array_column($desk->log->of('MCP request failed'), 'exception'));
        self::assertSame(['result.total is less than 1'], array_column($desk->log->of('MCP request failed'), 'rule'), 'the client is not told, so the log is');

        $desk->openInvoice->after = null;
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer(), 'so the same key can run it');
        self::assertSame(['failed', 'answered'], $desk->log->outcomes());
        self::assertSame([false, false], array_column($desk->log->of('MCP tool call'), 'replayed'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResultThatIsTooLargeDoesNotLeave(): void
    {
        $desk = new Desk(limits: new Limits(resultBytes: 37));

        self::assertSame(-32_603, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());
        self::assertSame(0, $desk->rows('invoices'));

        $desk->limits = new Limits(resultBytes: 38);
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
    }

    #[Test]
    public function aRefusalOfTheToolIsReadByTheClientAndUndoesTheEffect(): void
    {
        $desk = new Desk();
        $desk->openInvoice->after = static fn(): never => throw new InvoiceMissing();

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame('There is no such invoice.', $answer->text());
        self::assertSame([0, 0], [$desk->rows('invoices'), $desk->rows('idempotency_keys')]);
        self::assertSame(['refused_by_tool'], $desk->log->outcomes());
        self::assertStringNotContainsString('hunter2', $desk->log->text());
    }

    /** Nobody outside can act on it, so its text stays inside. The families are those of Specification ADR-001, decision 3. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('faults')]
    public function aFaultOfTheServerIsNoRefusalWhateverTextItHas(ClientSafe $fault): void
    {
        $desk = new Desk();
        $desk->openInvoice->after = static fn(): never => throw $fault;

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame([-32603, 'Internal error.'], [$answer->error(), $answer->at('error', 'message')]);
        self::assertSame(['failed'], $desk->log->outcomes());
        self::assertSame([$fault::class], array_column($desk->log->of('MCP request failed'), 'exception'));
    }

    /**
     * @return iterable<string, array{ClientSafe}>
     */
    public static function faults(): iterable
    {
        yield 'a configuration' => [new class (McpCode::InvalidLimit, 'why') extends ConfigurationException implements ClientSafe {
            public function clientMessage(): string
            {
                return 'The password of the ledger is out of date.';
            }
        }];
        yield 'a dependency' => [new class (McpCode::InvalidResult, 'why') extends ServerFault implements ClientSafe {
            public function clientMessage(): string
            {
                return 'The ledger on 10.0.0.7 does not answer.';
            }
        }];
        yield 'no family' => [new class ('why') extends RuntimeException implements ClientSafe {
            public function clientMessage(): string
            {
                return 'Line 7 of the ledger is broken.';
            }
        }];
    }

    /** It goes to the client as a result does, so it has the same limit. */
    #[Test]
    #[Group('fail-closed')]
    public function theTextOfARefusalHasTheLimitOfAResult(): void
    {
        $desk = new Desk(limits: new Limits(resultBytes: 100));
        $refusing = static fn(int $bytes): Closure => static fn(): never => throw new InvoiceMissing(str_repeat('x', $bytes));

        $desk->openInvoice->after = $refusing(100);
        self::assertSame(str_repeat('x', 100), $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->text());

        $desk->openInvoice->after = $refusing(101);
        self::assertSame(-32603, $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->error());

        self::assertSame(['refused_by_tool', 'failed'], $desk->log->outcomes());
        self::assertSame([InvalidResultException::class], array_column($desk->log->of('MCP request failed'), 'exception'));
        self::assertSame([0, 0], [$desk->rows('invoices'), $desk->rows('idempotency_keys')]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRateIsOfTheCaller(): void
    {
        $desk = new Desk(rate: new Rate(2));

        self::assertSame([false, false, true, true], array_map(static fn(): bool => $desk->call('tenant_report', '{"tenant":"acme"}')->isRefusal(), range(1, 4)));
        self::assertSame(2, $desk->writeReport->runs);
        self::assertSame('There were too many calls. Try again in 7 seconds.', $desk->call('tenant_report', '{"wrong":1}')->text(), 'counted before anything is read');

        $desk->caller = Caller::of('bento');
        self::assertTrue($desk->call('tenant_report', '{"tenant":"acme"}')->isAnswer());
        self::assertSame(['mcp:["acme","ana"]' => 5, 'mcp:["acme","bento"]' => 1], $desk->rate->used);
    }

    /** One limiter can serve many processes, and a subject is only unique in its tenant. */
    #[Test]
    #[Group('fail-closed')]
    public function oneSubjectInTwoTenantsIsTwoCallers(): void
    {
        $desk = new Desk(Caller::of('42', 'acme'), rate: new Rate(1));

        self::assertTrue($desk->call('tenant_report', '{"tenant":"acme"}')->isAnswer());
        self::assertTrue($desk->call('tenant_report', '{"tenant":"acme"}')->isRefusal());

        $desk->caller = Caller::of('42', 'globex');
        self::assertTrue($desk->call('tenant_report', '{"tenant":"globex"}')->isAnswer(), 'the calls of the other tenant are not counted');

        self::assertSame(['mcp:["acme","42"]' => 2, 'mcp:["globex","42"]' => 1], $desk->rate->used);
        self::assertSame([['42', 'acme'], ['42', 'acme'], ['42', 'globex']], $desk->log->callers());
        self::assertSame(['answered', 'too_many_calls', 'answered'], $desk->log->outcomes());
        self::assertCount(2, $desk->log->of('MCP tool call started'), 'a call over its rate starts nothing, and a flood writes one record each');
    }

    #[Test]
    public function aCallerWithoutATenantIsCountedAndRecordedWithoutOne(): void
    {
        $desk = new Desk(Caller::withoutTenant());
        $desk->call('find_invoice', '{"id":1}');
        $desk->rights->revoke('find_invoice');
        $desk->call('find_invoice', '{"id":1}');
        $desk->caller = null;
        $desk->call('find_invoice', '{"id":1}');

        self::assertSame(['mcp:[null,"ana"]' => 1], $desk->rate->used);
        self::assertSame([['ana', null], ['ana', null], [null, null]], $desk->log->callers());
    }

    /** An operator looks for who tried it, and in which trace. */
    #[Test]
    #[Group('fail-closed')]
    public function aRefusedCallIsRecordedWithItsCallerAndItsTrace(): void
    {
        $desk = new Desk();
        $desk->rights->yes = 1;
        $desk->say(self::traced('find_invoice', '{"id":1}'));
        $desk->rights->revoke('find_invoice');
        $desk->say(self::traced('find_invoice', '{"id":1}'));
        $desk->say(self::traced('no_such_tool', '{}'));

        $who = ['caller' => 'ana', 'tenant' => 'acme', 'trace' => self::TRACE];
        self::assertSame([
            ['tool' => 'find_invoice', ...$who, 'outcome' => 'not_allowed'],
            ['tool' => 'find_invoice', ...$who, 'outcome' => 'not_allowed'],
            ['tool' => null, ...$who, 'outcome' => 'unknown_tool'],
        ], $desk->log->of('MCP tool call'));
        self::assertSame([], $desk->log->of('MCP tool call started'));
    }

    /** Nobody was refused and nothing ran, so without the record an operator would not learn which call it was. */
    #[Test]
    #[Group('fail-closed')]
    public function aCallThatCouldNotBeDecidedIsRecordedToo(): void
    {
        $desk = new Desk();
        $desk->rights->broken = true;
        $desk->say(self::traced('find_invoice', '{"id":1}'));
        $desk->identity = static fn(): never => throw new RuntimeException('password=hunter2');
        $desk->say(self::traced('find_invoice', '{"id":1}'));

        self::assertSame([
            ['tool' => 'find_invoice', 'caller' => 'ana', 'tenant' => 'acme', 'trace' => self::TRACE, 'outcome' => 'failed'],
            ['tool' => 'find_invoice', 'caller' => null, 'tenant' => null, 'trace' => self::TRACE, 'outcome' => 'failed'],
        ], $desk->log->of('MCP tool call'));
        self::assertSame([self::TRACE, self::TRACE], array_column($desk->log->of('MCP request failed'), 'trace'));
        self::assertSame(0, $desk->findInvoice->runs);
    }

    /** What the authority takes is time of the call too. */
    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['open_invoice', self::ARGUMENTS])]
    #[TestWith(['find_invoice', '{"id":1}'])]
    public function nothingStartsAfterTheDeadline(string $tool, string $arguments): void
    {
        $desk = new Desk(limits: new Limits(callMilliseconds: 20));
        $desk->rights->takes = 30;

        $answer = $desk->call($tool, $arguments, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame('There was no time left to start the call.', $answer->text());
        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->findInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(['late'], $desk->log->outcomes());
    }

    #[Test]
    public function theLogTellsWhoCalledWhatAndHowItEndedAndNothingElse(): void
    {
        $desk = new Desk();
        $line = self::traced('find_invoice', '{"id":9}');

        $desk->say($line);
        $desk->say(str_replace(self::TRACE, self::TRACE . ' secret', $line));

        $who = ['tool' => 'find_invoice', 'caller' => 'ana', 'tenant' => 'acme'];
        self::assertSame([[...$who, 'trace' => self::TRACE], [...$who, 'trace' => null]], $desk->log->of('MCP tool call started'));
        $ends = $desk->log->of('MCP tool call');
        self::assertCount(2, $ends);
        self::assertSame(['tool', 'caller', 'tenant', 'trace', 'outcome', 'cancelled', 'replayed', 'milliseconds'], array_keys($ends[0]));
        self::assertSame(['find_invoice', 'ana', 'acme', self::TRACE, 'refused_by_tool', false, false], array_slice(array_values($ends[0]), 0, 7));
        self::assertNull($ends[1]['trace']);
        self::assertLessThan(1_000, $ends[0]['milliseconds']);
    }

    /** What ends the process while a tool runs leaves this record and no other. */
    #[Test]
    public function aCallIsRecordedBeforeItsToolStarts(): void
    {
        $desk = new Desk();
        $before = [];
        $desk->openInvoice->after = static function (Invoice $invoice) use ($desk, &$before): Invoice {
            $before = $desk->log->messages();

            return $invoice;
        };

        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());

        self::assertSame(['MCP server without a supervisor', 'MCP tool call started'], $before);
        self::assertSame([...$before, 'MCP tool call'], $desk->log->messages());
    }

    #[Test]
    #[Group('fail-closed')]
    #[TestWith(['open_invoice', self::ARGUMENTS])]
    #[TestWith(['find_invoice', '{"id":1}'])]
    public function aCallThatCannotBeRecordedDoesNotStart(string $tool, string $arguments): void
    {
        $desk = new Desk();
        $desk->log->fails = 'MCP tool call started';

        self::assertSame(-32_603, $desk->call($tool, $arguments, Desk::KEY)->error());

        self::assertSame([0, 0, 0], [$desk->openInvoice->runs, $desk->findInvoice->runs, $desk->rows('idempotency_keys')]);
        self::assertSame(['failed'], $desk->log->outcomes());
    }

    #[Test]
    public function theLogTellsAReplayFromAFirstRun(): void
    {
        $desk = new Desk();
        $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);
        $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame(1, $desk->openInvoice->runs);
        self::assertSame(['answered', 'answered'], $desk->log->outcomes());
        self::assertSame([false, true], array_column($desk->log->of('MCP tool call'), 'replayed'));
    }

    /** The effect stays, and nobody read its answer. */
    #[Test]
    public function theLogTellsThatTheClientHadCancelledTheCall(): void
    {
        $desk = new Desk();
        [$client, $server] = Talk::pair();
        $output = Talk::file();
        fwrite($client, Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY) . "\n");
        $desk->openInvoice->after = static function (Invoice $invoice) use ($client): Invoice {
            fwrite($client, Desk::cancel() . "\n");
            fclose($client);

            return $invoice;
        };

        $desk->server()->serve(Wire::of($server, $output));

        rewind($output);
        self::assertSame('', stream_get_contents($output));
        self::assertSame(1, $desk->rows('invoices'));
        self::assertSame(['answered'], $desk->log->outcomes());
        self::assertSame([true], array_column($desk->log->of('MCP tool call'), 'cancelled'));
    }

    #[Test]
    public function aServerWithoutASupervisorSaysSo(): void
    {
        $desk = new Desk();
        $desk->say(Desk::request('server/discover'));

        self::assertSame('MCP server without a supervisor', $desk->log->all[0]['message']);
    }

    #[Test]
    public function aNameIsOfOneTool(): void
    {
        $desk = new Desk();
        $twice = new Desk(more: [new ReadingTool(new ToolInfo('find_invoice', 'Another one.'), TypedObject::of(InvoiceNumber::class), TypedObject::of(Invoice::class), new FindInvoice($desk->pdo))]);

        try {
            $twice->server();
            self::fail('a client could not tell them apart');
        } catch (InvalidToolException $refused) {
            self::assertSame('find_invoice', $refused->tool);
        }
    }

    /** One tools/call that belongs to a trace of the client. */
    private static function traced(string $tool, string $arguments): string
    {
        return Desk::request('tools/call', '"name":"' . $tool . '","arguments":' . $arguments, meta: ',"traceparent":"' . self::TRACE . '"');
    }

    /**
     * @return list<mixed>
     */
    private static function names(Desk $desk): array
    {
        $tools = $desk->say(Desk::request('tools/list'))->at('result', 'tools');

        return is_array($tools) ? array_column($tools, 'name') : throw new LogicException('No list.');
    }

    private static function object(string $json): JsonObject
    {
        $value = StrictJsonReader::read($json);

        return $value instanceof JsonObject ? $value : throw new LogicException('Not an object.');
    }

    private static function canonical(mixed $value): string
    {
        return CanonicalJson::of(StrictJsonReader::read(json_encode($value, JSON_THROW_ON_ERROR)));
    }
}
