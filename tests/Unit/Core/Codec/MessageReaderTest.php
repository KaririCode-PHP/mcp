<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\Failure;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Notification;
use KaririCode\Mcp\Core\Codec\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The bounds and the kinds. What each message is answered with is in the
 * tables of the proof (ProofCasesTest).
 */
final class MessageReaderTest extends TestCase
{
    #[Test]
    public function aMessageHasTheNamesOfTheLimitAndNotOneMore(): void
    {
        $reader = new MessageReader(names: 4);

        self::assertInstanceOf(Request::class, $reader->read('{"jsonrpc":"2.0","id":1,"method":"m","params":{}}'));
        self::assertInstanceOf(Request::class, $reader->read('{"jsonrpc" : "2.0", "id" :1,"method":"a:b:c:d:e","params":{}}'), 'colons in a text');
        self::assertInstanceOf(Request::class, $reader->read('{"jsonrpc":"2.0","id":"\\":\\":\\":\\":","method":"m","params":{}}'), 'and behind quotes in a text');

        $refused = $reader->read('{"jsonrpc":"2.0","id":1,"method":"m","params":{"a" :1}}');
        self::assertInstanceOf(Failure::class, $refused);
        self::assertSame('Invalid Request: a message has at most 4 names.', $refused->message);
        self::assertNull($refused->id);
    }

    /**
     * A quote inside a text is not looked at again, or 1 MiB of them takes a
     * minute.
     *
     * @param class-string $kind
     */
    #[Test]
    #[TestWith(['"}}', Request::class])]
    #[TestWith(['', Failure::class])]
    #[TestWith(['\\', Failure::class])]
    public function aLongTextIsReadOnce(string $end, string $kind): void
    {
        $line = '{"jsonrpc":"2.0","id":1,"method":"m","params":{"text":"' . str_repeat('\\\\a: \\"b\\": ', 80_000) . $end;
        $began = hrtime(true);

        self::assertInstanceOf($kind, new MessageReader(names: 5)->read($line));
        self::assertLessThan(2_000, intdiv(hrtime(true) - $began, 1_000_000));
    }

    /** What an escape stands for is a text, also when it reads like another escape. */
    #[Test]
    public function aTextIsDecodedOnce(): void
    {
        $request = new MessageReader()->read('{"jsonrpc":"2.0","id":1,"method":"m","params":{"text":"\u005cu0041 %41 &amp;"}}');

        self::assertInstanceOf(Request::class, $request);
        self::assertSame(['text' => '\u0041 %41 &amp;'], $request->params->members);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith([" \t\r"])]
    #[TestWith(['{"jsonrpc":"2.0","method":"m","params":[]}'])]
    #[TestWith(['{"jsonrpc":"1.0","method":"m"}'])]
    #[TestWith(['{"method":"m","params":{}}'])]
    #[TestWith(['{"jsonrpc":"2.0","id":1,"result":{}}'])]
    #[TestWith(['{"jsonrpc":"2.0","id":1,"error":{}}'])]
    public function someLinesAreNeverAnswered(string $line): void
    {
        self::assertNull(new MessageReader()->read($line));
    }

    #[Test]
    public function aNotificationHasNoId(): void
    {
        $notification = new MessageReader()->read('{"jsonrpc":"2.0","method":"m"}');

        self::assertInstanceOf(Notification::class, $notification);
        self::assertSame(['m', []], [$notification->method, $notification->params->members]);
    }
}
