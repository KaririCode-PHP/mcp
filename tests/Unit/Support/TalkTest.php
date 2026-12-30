<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Support;

use KaririCode\Mcp\Tests\Support\Talk;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

final class TalkTest extends TestCase
{
    #[Test]
    public function aReadyReadPreservesTheSocketMode(): void
    {
        [$reader, $writer] = Talk::pair();
        fwrite($writer, 'data');
        self::assertSame('data', Talk::readExpected($reader, 4));
        self::assertTrue(stream_get_meta_data($reader)['blocked']);
        fclose($writer);
        self::assertSame('', Talk::readExpected($reader, 1));
        self::assertTrue(feof($reader));
    }

    #[Test]
    public function missingFixtureOutputFailsAnAssertion(): void
    {
        [$reader, $writer] = Talk::pair();

        self::assertTrue(is_resource($writer));
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('The expected fixture output was not ready.');
        Talk::readExpected($reader, 1);
    }
}
