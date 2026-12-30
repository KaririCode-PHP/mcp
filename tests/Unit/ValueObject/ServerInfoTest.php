<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Mcp\Exception\InvalidServerInfoException;
use KaririCode\Mcp\ValueObject\ServerInfo;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ServerInfoTest extends TestCase
{
    #[Test]
    public function theNameAndTheVersionAreTextsOfTheApplication(): void
    {
        $info = new ServerInfo(name: 'Faturas de São Paulo', version: '2026.12-β');

        self::assertSame(['Faturas de São Paulo', '2026.12-β'], [$info->name, $info->version]);
    }

    /** Both are in each answer. The server would start with such a text, and every answer would be "Internal error." */
    #[Test]
    #[TestWith(['name', "\xff", '1.0.0'])]
    #[TestWith(['name', '', '1.0.0'])]
    #[TestWith(['name', " \n", '1.0.0'])]
    #[TestWith(['version', 'invoices', "1.0.0\xc3"])]
    #[TestWith(['version', 'invoices', ''])]
    public function aTextThatNoClientCanReadIsRefused(string $member, string $name, string $version): void
    {
        try {
            new ServerInfo($name, $version);
            self::fail('every answer would fail');
        } catch (InvalidServerInfoException $refused) {
            self::assertSame($member, $refused->member);
        }
    }
}
