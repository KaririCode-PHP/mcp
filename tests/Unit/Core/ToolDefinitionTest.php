<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core;

use KaririCode\Mcp\Core\ToolDefinition;
use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\InvoiceNumber;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\Serializer\Exception\UnencodableDataException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final readonly class WithABoundThatNoDoubleKeeps
{
    public function __construct(#[Property(maximum: 9_007_199_254_740_993)] public float $number) {}
}

final class ToolDefinitionTest extends TestCase
{
    /** One definition that cannot be written would take the whole list with it, at each request. */
    #[Test]
    #[TestWith(["Jos\xE9", InvoiceNumber::class])]
    #[TestWith(['Weighs an invoice.', WithABoundThatNoDoubleKeeps::class])]
    public function aDefinitionThatCannotBeSentStopsTheRegistration(string $description, string $input): void
    {
        self::assertTrue(class_exists($input));

        try {
            ToolDefinition::of(info: new ToolInfo('weigh', $description), input: TypedObject::of($input), output: TypedObject::of(InvoiceNumber::class), changes: false);
            self::fail('it was taken');
        } catch (InvalidToolException $refused) {
            self::assertStringContainsString('weigh', $refused->getMessage());
            self::assertInstanceOf(UnencodableDataException::class, $refused->getPrevious());
        }
    }
}
