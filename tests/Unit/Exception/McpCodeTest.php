<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Mcp\Exception\InvalidLimitException;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\Exception\KeyNotKeptException;
use KaririCode\Mcp\Exception\McpCode;
use KaririCode\Mcp\Exception\McpException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Exception\StreamsTakenException;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class McpCodeTest extends TestCase
{
    /**
     * @param class-string $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsCodeAndItsFamily(McpException $failure, McpCode $code, string $family): void
    {
        self::assertInstanceOf($family, $failure);
        self::assertStringStartsWith("[MCP_{$code->value}] ", $failure->getMessage());
        self::assertSame($code->value, $failure->getCode());
    }

    /**
     * @return iterable<string, array{McpException, McpCode, class-string}>
     */
    public static function failures(): iterable
    {
        yield 'the name of a tool' => [InvalidToolException::nameOutOfForm(), McpCode::InvalidTool, Configuration::class];
        yield 'its description' => [InvalidToolException::withoutDescription('t'), McpCode::InvalidTool, Configuration::class];
        yield 'a name that is taken' => [InvalidToolException::nameTaken('t'), McpCode::InvalidTool, Configuration::class];
        yield 'a type' => [UnsupportedTypeException::because('T', 'rule'), McpCode::UnsupportedType, Configuration::class];
        yield 'a limit' => [InvalidLimitException::outOfRange('l', 1, 2), McpCode::InvalidLimit, Configuration::class];
        yield 'a value' => [RefusedValueException::because('rule'), McpCode::RefusedValue, Validation::class];
        yield 'a result' => [InvalidResultException::because('rule'), McpCode::InvalidResult, Runtime::class];
        yield 'a result that is no JSON' => [InvalidResultException::notJson(new RuntimeException('why')), McpCode::InvalidResult, Runtime::class];
        yield 'a large result' => [InvalidResultException::tooLarge(1), McpCode::InvalidResult, Runtime::class];
        yield 'the streams' => [StreamsTakenException::forTheProtocol(), McpCode::StreamsTaken, Runtime::class];
        yield 'a store' => [KeyNotKeptException::storeOutsideTheTransaction(), McpCode::KeyNotKept, Configuration::class];
        yield 'a tenant' => [KeyNotKeptException::callerWithoutTenant('tenant_id'), McpCode::KeyNotKept, Configuration::class];
        yield 'a claim' => [KeyNotKeptException::claimLost(), McpCode::KeyNotKept, Configuration::class];
    }

    #[Test]
    public function theCodesAreInTheirBlock(): void
    {
        self::assertSame(['MCP', 5600, 5699], [McpCode::prefix(), McpCode::block()->first, McpCode::block()->last]);

        foreach (McpCode::cases() as $code) {
            self::assertTrue($code->value >= 5600 && $code->value <= 5699);
        }
    }

    #[Test]
    public function theCauseOfAResultThatIsNoJsonIsKept(): void
    {
        $cause = new RuntimeException('why');

        self::assertSame($cause, InvalidResultException::notJson($cause)->getPrevious());
    }
}
