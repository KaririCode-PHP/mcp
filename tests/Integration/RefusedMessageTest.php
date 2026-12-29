<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Mcp\Tests\Support\Desk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Only the client reads the answer to a message like these, so without a record nobody would see that it tried. */
#[Group('fail-closed')]
final class RefusedMessageTest extends TestCase
{
    private const string TRACE = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01';

    private const string TRACED = ',"traceparent":"' . self::TRACE . '"';

    private const string CALL = '"name":"open_invoice","arguments":{"customer":"hunter2"}';

    /** @return iterable<string, array{string, int, string, ?string}> each message with a text of its client */
    public static function messages(): iterable
    {
        yield 'no JSON' => ['{"hunter2"', -32_700, 'Parse error.', null];
        yield 'a repeated name' => ['{"hunter2":1,"hunter2":2}', -32_600, 'Invalid Request: a repeated name or a number that would change, at byte 13.', null];
        yield 'no object' => ['["hunter2"]', -32_600, 'Invalid Request: a message is one JSON object.', null];
        yield 'an id of another type' => ['{"jsonrpc":"2.0","id":["hunter2"],"method":"tools/list"}', -32_600, 'Invalid Request: id is not a string or a 64-bit integer in plain digits.', null];
        yield 'another revision' => [str_replace('2026-07-28', 'hunter2', Desk::request('tools/list', meta: self::TRACED)), -32_022, 'Unsupported protocol version.', null];
        yield 'another method' => [Desk::request('hunter2', meta: self::TRACED), -32_601, 'Method not found.', self::TRACE];
        yield 'a cursor' => [Desk::request('tools/list', '"cursor":"hunter2"', meta: self::TRACED), -32_602, 'Invalid params: unknown cursor.', self::TRACE];
        yield 'arguments of another type' => [Desk::request('tools/call', '"name":"open_invoice","arguments":"hunter2"', meta: self::TRACED), -32_602, 'Invalid params: arguments is not an object.', self::TRACE];
        yield 'an effect without the extension' => [Desk::request('tools/call', self::CALL, meta: self::TRACED), -32_021, 'Missing required client capability.', self::TRACE];
        yield 'an effect without a key' => [Desk::request('tools/call', self::CALL, '{"extensions":{"org.kariricode/idempotency":{}}}', self::TRACED), -32_602, 'Invalid params: _meta.org.kariricode/idempotencyKey is not a text of 16 to 255 letters, digits, "-", ".", "_" or "~".', self::TRACE];
    }

    #[Test]
    #[DataProvider('messages')]
    public function itHasOneRecordWithTheReasonAndNoTextOfItsClient(string $line, int $code, string $reason, ?string $trace): void
    {
        $desk = new Desk();

        self::assertSame($code, $desk->say($line)->error());
        self::assertSame(['MCP server without a supervisor', 'MCP message refused'], $desk->log->messages());
        self::assertSame(['level' => 'notice', 'message' => 'MCP message refused', 'context' => ['code' => $code, 'reason' => $reason, 'trace' => $trace]], $desk->log->all[1] ?? null);
    }

    /** The record of a call says who it was, so a second one would only count the attempt twice. */
    #[Test]
    public function aCallThatHasItsOwnRecordGetsNoOther(): void
    {
        $desk = new Desk();
        $desk->call('no_such_tool', '{}');
        $desk->call('find_invoice', '{"id":"hunter2"}');
        $desk->rights->revoke('find_invoice');
        $desk->call('find_invoice', '{"id":1}');

        self::assertSame(['unknown_tool', 'invalid_arguments', 'not_allowed'], $desk->log->outcomes());
        self::assertSame([], $desk->log->of('MCP message refused'));
    }
}
