<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Mcp\Exception\InvalidLimitException;
use KaririCode\Mcp\ValueObject\SupervisorLimits;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SupervisorLimitsTest extends TestCase
{
    private const array LEAST = ['callMilliseconds' => 1, 'memoryBytes' => 1, 'writtenBytes' => 1, 'processes' => 0];

    #[Test]
    public function theSmallestLimitsAreTaken(): void
    {
        self::assertSame(self::LEAST, get_object_vars(new SupervisorLimits(...self::LEAST)));
        self::assertSame(86_400_000, new SupervisorLimits(...[...self::LEAST, 'callMilliseconds' => 86_400_000])->callMilliseconds);
        self::assertSame(32_768, new SupervisorLimits(...[...self::LEAST, 'processes' => 32_768])->processes);
    }

    #[Test]
    #[TestWith(['callMilliseconds', 0, 86_400_000])]
    #[TestWith(['callMilliseconds', 86_400_001, 86_400_000])]
    #[TestWith(['memoryBytes', 0, PHP_INT_MAX])]
    #[TestWith(['writtenBytes', 0, PHP_INT_MAX])]
    #[TestWith(['processes', -1, 32_768])]
    #[TestWith(['processes', 32_769, 32_768])]
    public function aLimitOutOfItsRangeIsRefused(string $limit, int $value, int $most): void
    {
        try {
            new SupervisorLimits(...[...self::LEAST, $limit => $value]);
            self::fail("{$limit} takes {$value}");
        } catch (InvalidLimitException $refused) {
            self::assertSame([$limit, self::LEAST[$limit] ?? null, $most], [$refused->limit, $refused->least, $refused->most]);
        }
    }
}
