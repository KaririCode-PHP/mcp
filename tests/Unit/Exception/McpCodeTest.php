<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Exception;

use Closure;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Mcp\Core\Violation;
use KaririCode\Mcp\Exception\InvalidLimitException;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\InvalidServerInfoException;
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
     * @param array<string, mixed>    $data   what the failure holds, by the names of its properties
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsCodeItsFamilyAndItsData(Closure $make, McpCode $code, string $family, array $data = []): void
    {
        $failure = $make();

        self::assertInstanceOf($family, $failure);
        self::assertStringStartsWith("[MCP_{$code->value}] ", $failure->getMessage());
        self::assertSame($code->value, $failure->getCode());

        $held = array_diff_key(get_object_vars($failure), ['errorCode' => true]);
        self::assertSame($data, array_filter($held, static fn(mixed $value): bool => $value !== null && $value !== []));
    }

    /**
     * @return iterable<string, array{0: Closure(): McpException, 1: McpCode, 2: class-string, 3?: array<string, mixed>}>
     */
    public static function failures(): iterable
    {
        $violation = new Violation(field: 'arguments.number', code: 'minimum', rule: 'is less than 1');
        $refusal = Recorded::late();

        yield 'the name of a tool' => [static fn(): McpException => InvalidToolException::nameOutOfForm(), McpCode::InvalidTool, Configuration::class];
        yield 'its description' => [static fn(): McpException => InvalidToolException::withoutDescription('t'), McpCode::InvalidTool, Configuration::class, ['tool' => 't']];
        yield 'a name that is taken' => [static fn(): McpException => InvalidToolException::nameTaken('t'), McpCode::InvalidTool, Configuration::class, ['tool' => 't']];
        yield 'a definition that is no JSON' => [static fn(): McpException => InvalidToolException::notJson('t', new RuntimeException('why')), McpCode::InvalidTool, Configuration::class, ['tool' => 't']];
        yield 'a type' => [static fn(): McpException => UnsupportedTypeException::uncheckedKeywords('T::$at', ['format']), McpCode::UnsupportedType, Configuration::class, ['type' => 'T::$at', 'keywords' => ['format']]];
        yield 'a limit' => [static fn(): McpException => InvalidLimitException::outOfRange('l', 1, 2), McpCode::InvalidLimit, Configuration::class, ['limit' => 'l', 'least' => 1, 'most' => 2]];
        yield 'the name of the server' => [static fn(): McpException => InvalidServerInfoException::unreadable('name'), McpCode::InvalidServerInfo, Configuration::class, ['member' => 'name']];
        yield 'a value' => [static fn(): McpException => RefusedValueException::doesNotFit($violation), McpCode::RefusedValue, Validation::class, ['violation' => $violation]];
        yield 'a result' => [static fn(): McpException => InvalidResultException::doesNotFit($violation), McpCode::InvalidResult, Configuration::class, ['violation' => $violation]];
        yield 'a result that is no JSON' => [static fn(): McpException => InvalidResultException::notJson(new RuntimeException('why')), McpCode::InvalidResult, Configuration::class];
        yield 'a large result' => [static fn(): McpException => InvalidResultException::tooLarge(1), McpCode::InvalidResult, Configuration::class, ['bytes' => 1]];
        yield 'the streams' => [static fn(): McpException => StreamsTakenException::forTheProtocol(), McpCode::StreamsTaken, Runtime::class];
        yield 'a store' => [static fn(): McpException => KeyNotKeptException::storeOutsideTheTransaction(), McpCode::KeyNotKept, Configuration::class];
        yield 'a tenant' => [static fn(): McpException => KeyNotKeptException::callerWithoutTenant('tenant_id'), McpCode::KeyNotKept, Configuration::class, ['claim' => 'tenant_id']];
        yield 'the supervisor' => [static fn(): McpException => SupervisionException::systemNotSupported(), McpCode::Supervision, Configuration::class];
        yield 'a server that does not start' => [static fn(): McpException => SupervisionException::serverNotStarted(), McpCode::Supervision, Configuration::class];
        yield 'a supervisor without signals' => [static fn(): McpException => SupervisionException::signalsNotSupported(), McpCode::Supervision, Configuration::class];
        yield 'a claim that is undone' => [static fn(): McpException => OperationRefusedException::afterTheClaim($refusal), McpCode::OperationRefused, Conflict::class, ['refusal' => $refusal]];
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
    public function theCauseIsKept(): void
    {
        $cause = new RuntimeException('why');

        self::assertSame($cause, InvalidResultException::notJson($cause)->getPrevious());
        self::assertSame($cause, InvalidToolException::notJson('t', $cause)->getPrevious());
        self::assertSame($cause, UnsupportedTypeException::withoutSchema('T', $cause)->getPrevious());
    }
}
