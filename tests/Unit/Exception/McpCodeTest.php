<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Exception;

use Closure;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Mcp\Exception\InvalidLimitException;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\Exception\KeyNotKeptException;
use KaririCode\Mcp\Exception\McpCode;
use KaririCode\Mcp\Exception\McpException;
use KaririCode\Mcp\Exception\OperationRefusedException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Exception\StreamsTakenException;
use KaririCode\Mcp\Exception\SupervisionException;
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\Mcp\ValueObject\Recorded;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class McpCodeTest extends TestCase
{
    /**
     * @param Closure(): McpException $make
     * @param class-string            $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsCodeAndItsFamily(Closure $make, McpCode $code, string $family): void
    {
        $failure = $make();

        self::assertInstanceOf($family, $failure);
        self::assertStringStartsWith("[MCP_{$code->value}] ", $failure->getMessage());
        self::assertSame($code->value, $failure->getCode());
    }

    /**
     * @return iterable<string, array{Closure(): McpException, McpCode, class-string}>
     */
    public static function failures(): iterable
    {
        yield 'the name of a tool' => [static fn(): McpException => InvalidToolException::nameOutOfForm(), McpCode::InvalidTool, Configuration::class];
        yield 'its description' => [static fn(): McpException => InvalidToolException::withoutDescription('t'), McpCode::InvalidTool, Configuration::class];
        yield 'a name that is taken' => [static fn(): McpException => InvalidToolException::nameTaken('t'), McpCode::InvalidTool, Configuration::class];
        yield 'a definition that is no JSON' => [static fn(): McpException => InvalidToolException::notJson('t', new RuntimeException('why')), McpCode::InvalidTool, Configuration::class];
        yield 'a type' => [static fn(): McpException => UnsupportedTypeException::because('T', 'rule'), McpCode::UnsupportedType, Configuration::class];
        yield 'a limit' => [static fn(): McpException => InvalidLimitException::outOfRange('l', 1, 2), McpCode::InvalidLimit, Configuration::class];
        yield 'a value' => [static fn(): McpException => RefusedValueException::because('rule'), McpCode::RefusedValue, Validation::class];
        yield 'a result' => [static fn(): McpException => InvalidResultException::because('rule'), McpCode::InvalidResult, Runtime::class];
        yield 'a result that is no JSON' => [static fn(): McpException => InvalidResultException::notJson(new RuntimeException('why')), McpCode::InvalidResult, Runtime::class];
        yield 'a large result' => [static fn(): McpException => InvalidResultException::tooLarge(1), McpCode::InvalidResult, Runtime::class];
        yield 'the streams' => [static fn(): McpException => StreamsTakenException::forTheProtocol(), McpCode::StreamsTaken, Runtime::class];
        yield 'a store' => [static fn(): McpException => KeyNotKeptException::storeOutsideTheTransaction(), McpCode::KeyNotKept, Configuration::class];
        yield 'a tenant' => [static fn(): McpException => KeyNotKeptException::callerWithoutTenant('tenant_id'), McpCode::KeyNotKept, Configuration::class];
        yield 'the supervisor' => [static fn(): McpException => SupervisionException::systemNotSupported(), McpCode::Supervision, Runtime::class];
        yield 'a server that does not start' => [static fn(): McpException => SupervisionException::serverNotStarted(), McpCode::Supervision, Runtime::class];
        yield 'a supervisor without signals' => [static fn(): McpException => SupervisionException::signalsNotSupported(), McpCode::Supervision, Runtime::class];
        yield 'a claim that is undone' => [static fn(): McpException => OperationRefusedException::afterTheClaim(Recorded::late()), McpCode::OperationRefused, Conflict::class];
        yield 'a claim' => [static fn(): McpException => KeyNotKeptException::claimLost(), McpCode::KeyNotKept, Configuration::class];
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
