<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Mcp\Exception\InvalidToolException;
use KaririCode\Mcp\ValueObject\ToolInfo;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ToolInfoTest extends TestCase
{
    #[Test]
    public function aNameHasTheFormOfTheProtocol(): void
    {
        foreach (['a', 'find_invoice', 'Admin.tools-list.2', str_repeat('n', 128)] as $name) {
            self::assertSame($name, new ToolInfo($name, 'Does it.')->name);
        }
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['with space'])]
    #[TestWith(['fatura/é'])]
    #[TestWith(["name\n"])]
    public function anotherFormIsRefused(string $name): void
    {
        $this->expectExceptionMessage('The name of a tool has 1 to 128 ASCII letters, digits, "_", "-" or ".".');

        new ToolInfo($name, 'Does it.');
    }

    #[Test]
    public function aNameThatIsTooLongIsRefused(): void
    {
        $this->expectException(InvalidToolException::class);

        new ToolInfo(str_repeat('n', 129), 'Does it.');
    }

    #[Test]
    public function aToolWithoutADescriptionIsRefused(): void
    {
        try {
            new ToolInfo('find_invoice', " \n");
            self::fail('a client could not choose it');
        } catch (InvalidToolException $refused) {
            self::assertSame(InvalidToolException::withoutDescription('find_invoice')->getMessage(), $refused->getMessage());
            self::assertSame('find_invoice', $refused->tool);
        }
    }
}
