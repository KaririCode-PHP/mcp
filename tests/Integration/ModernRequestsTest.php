<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\ToolInfo;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final readonly class InvoiceId
{
    public function __construct(public string $invoice_id) {}
}

/**
 * The four requests that the draft of the specification wrote before there was
 * a server (tests/fixtures/modern-requests.json), sent to this one.
 */
#[Group('fail-closed')]
final class DraftFixturesTest extends TestCase
{
    #[Test]
    public function discoveryNeedsNoHandshake(): void
    {
        $answer = self::desk()->say(self::request(1));

        self::assertSame(['2026-07-28'], $answer->at('result', 'supportedVersions'));
        self::assertSame(['extensions', 'tools'], self::names($answer->at('result', 'capabilities')));
    }

    #[Test]
    public function aValidRequestIsNotAGrant(): void
    {
        $desk = self::desk();
        $desk->rights->revoke('invoice.read');

        self::assertSame(-32_602, $desk->say(self::request(2))->error());
        self::assertSame(['not_allowed'], $desk->log->outcomes());
    }

    #[Test]
    public function aTenantInTheArgumentsIsRefused(): void
    {
        $desk = self::desk();
        $answer = $desk->say(self::request(3));

        self::assertTrue($answer->isRefusal());
        self::assertStringContainsString('not declared', $answer->text());
        self::assertSame([], $desk->rights->inputs());
    }

    #[Test]
    public function anotherRevisionIsNotServedInAnotherWay(): void
    {
        $answer = self::desk()->say(self::request(4));

        self::assertSame(-32_022, $answer->error());
        self::assertSame(['requested' => '1900-01-01', 'supported' => ['2026-07-28']], $answer->at('error', 'data'));
    }

    private static function desk(): Desk
    {
        $handler = new /** @implements ToolHandler<InvoiceId, InvoiceId> */ class implements ToolHandler {
            public function handle(object $input, Invocation $invocation): never
            {
                throw new LogicException('No fixture may get here.');
            }
        };

        return new Desk(more: [new ReadingTool(new ToolInfo('invoice.read', 'Reads one invoice.'), TypedObject::of(InvoiceId::class), TypedObject::of(InvoiceId::class), $handler)]);
    }

    private static function request(int $id): string
    {
        $fixtures = Answer::read((string) file_get_contents(__DIR__ . '/../fixtures/modern-requests.json'));

        foreach (array_keys($fixtures->message) as $number) {
            if ($fixtures->at($number, 'request', 'id') === $id) {
                return self::objects(json_encode($fixtures->at($number, 'request'), JSON_THROW_ON_ERROR));
            }
        }

        throw new LogicException("No fixture has the id {$id}.");
    }

    /** What json_decode() made a list of was an object without members. */
    private static function objects(string $json): string
    {
        return str_replace('"io.modelcontextprotocol\\/clientCapabilities":[]', '"io.modelcontextprotocol\\/clientCapabilities":{}', $json);
    }

    /**
     * @return list<array-key>
     */
    private static function names(mixed $object): array
    {
        $names = is_array($object) ? array_keys($object) : [];
        sort($names);

        return $names;
    }
}
