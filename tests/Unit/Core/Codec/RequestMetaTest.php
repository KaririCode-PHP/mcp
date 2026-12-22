<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Codec;

use KaririCode\Mcp\Core\Codec\CallParams;
use KaririCode\Mcp\Core\Codec\Failure;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Request;
use KaririCode\Mcp\Core\Codec\RequestMeta;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The members of the metadata, by the schema of the revision. The proof
 * compares the same rules with the official schema.
 */
final class RequestMetaTest extends TestCase
{
    private const string CAPABILITIES = '"io.modelcontextprotocol/clientCapabilities":';

    private const string CLIENT = '"io.modelcontextprotocol/clientInfo":';

    #[Test]
    #[TestWith([self::CAPABILITIES . '{"elicitation":{"form":{},"url":{}},"sampling":{"context":{},"tools":{}},"roots":{},"experimental":{"x":{}},"extensions":{"y":{}}}'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","title":"t","description":"d","websiteUrl":"u","icons":[{"src":"s","mimeType":"m","sizes":["1x1"],"theme":"dark"},{"src":"s","theme":"light"}]}'])]
    #[TestWith([self::CAPABILITIES . '{},"io.modelcontextprotocol/logLevel":"debug","progressToken":"t"'])]
    #[TestWith([self::CAPABILITIES . '{},"io.modelcontextprotocol/logLevel":"emergency","progressToken":7,"anything":["else"]'])]
    public function whatTheSchemaAllowsIsTaken(string $members): void
    {
        self::assertInstanceOf(RequestMeta::class, RequestMeta::of(self::request($members)));
    }

    #[Test]
    #[TestWith([self::CAPABILITIES . '[]', 'clientCapabilities is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"elicitation":{"form":1}}', 'elicitation.form is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"elicitation":{"url":1}}', 'elicitation.url is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"experimental":{"x":1}}', 'experimental.* is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"extensions":{"y":1}}', 'extensions.* is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"roots":1}', 'roots is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"sampling":{"context":1}}', 'sampling.context is not an object'])]
    #[TestWith([self::CAPABILITIES . '{"sampling":{"tools":1}}', 'sampling.tools is not an object'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"version":"1"}', 'clientInfo has no name'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n"}', 'clientInfo has no version'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":1,"version":"1"}', 'clientInfo.name is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":1}', 'clientInfo.version is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","title":1}', 'clientInfo.title is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","description":1}', 'clientInfo.description is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","websiteUrl":1}', 'clientInfo.websiteUrl is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","icons":[{}]}', 'icons[] has no src'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","icons":[{"src":1}]}', 'icons[].src is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","icons":[{"src":"s","mimeType":1}]}', 'icons[].mimeType is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","icons":[{"src":"s","sizes":[1]}]}', 'icons[].sizes[] is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},' . self::CLIENT . '{"name":"n","version":"1","icons":[{"src":"s","theme":"blue"}]}', 'icons[].theme is not one of: dark, light'])]
    #[TestWith([self::CAPABILITIES . '{},"io.modelcontextprotocol/logLevel":"loud"', 'logLevel is not one of'])]
    #[TestWith([self::CAPABILITIES . '{},"progressToken":1.5', '_meta.progressToken is not a string'])]
    #[TestWith([self::CAPABILITIES . '{},"progressToken":null', '_meta.progressToken is not a string'])]
    public function whatTheSchemaDoesNotAllowIsRefused(string $members, string $rule): void
    {
        $refused = RequestMeta::of(self::request($members));

        self::assertInstanceOf(Failure::class, $refused);
        self::assertStringContainsString($rule, $refused->message);
        self::assertStringEndsWith('; this server speaks 2026-07-28.', $refused->message);
    }

    #[Test]
    #[TestWith(['{}', false])]
    #[TestWith(['{"extensions":{}}', false])]
    #[TestWith(['{"extensions":{"other":{}}}', false])]
    #[TestWith(['{"extensions":{"org.kariricode/idempotency":{}}}', true])]
    #[TestWith(['{"org.kariricode/idempotency":{}}', false])]
    public function anExtensionIsDeclaredByAnObjectUnderItsName(string $capabilities, bool $declared): void
    {
        $meta = RequestMeta::of(self::request(self::CAPABILITIES . $capabilities));

        self::assertInstanceOf(RequestMeta::class, $meta);
        self::assertSame($declared, $meta->declaresExtension('org.kariricode/idempotency'));
    }

    #[Test]
    #[TestWith(['{"name":"t","requestState":1}', 'params.requestState is not a string'])]
    #[TestWith(['{"name":"t","inputResponses":{"a":1}}', 'params.inputResponses.* is not an object'])]
    #[TestWith(['{"name":1}', 'name is not a string'])]
    #[TestWith(['{"name":"t","arguments":[]}', 'arguments is not an object'])]
    public function theOtherMembersOfACallHaveTheirShapeToo(string $params, string $rule): void
    {
        $request = new MessageReader()->read('{"jsonrpc":"2.0","id":1,"method":"tools/call","params":' . $params . '}');
        $refused = $request instanceof Request ? CallParams::of($request) : null;

        self::assertInstanceOf(Failure::class, $refused);
        self::assertStringContainsString($rule, $refused->message);
    }

    private static function request(string $members): Request
    {
        $request = new MessageReader()->read('{"jsonrpc":"2.0","id":1,"method":"m","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28",' . $members . '}}}');

        return $request instanceof Request ? $request : throw new LogicException('Not a request.');
    }
}
