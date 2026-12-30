<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\ValueObject;

use KaririCode\Mcp\Exception\InvalidLimitException;
use KaririCode\Mcp\ValueObject\Budget;
use KaririCode\Mcp\ValueObject\Limits;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LimitsTest extends TestCase
{
    #[Test]
    #[TestWith(['callMilliseconds', 86_400_000])]
    #[TestWith(['messageBytes', 1_073_741_824])]
    #[TestWith(['messageNames', 1_073_741_824])]
    #[TestWith(['resultBytes', 1_073_741_824])]
    #[TestWith(['writeMilliseconds', 86_400_000])]
    public function eachLimitHasARange(string $limit, int $most): void
    {
        self::assertSame([1, $most], array_map(static fn(int $value): mixed => get_object_vars(new Limits(...[$limit => $value]))[$limit], [1, $most]));

        foreach ([0, $most + 1] as $value) {
            try {
                new Limits(...[$limit => $value]);
                self::fail("{$limit} takes {$value}");
            } catch (InvalidLimitException $refused) {
                self::assertSame([$limit, 1, $most], [$refused->limit, $refused->least, $refused->most]);
            }
        }
    }

    #[Test]
    public function theDefaultsAreTheDocumentedOnes(): void
    {
        self::assertSame(
            ['callMilliseconds' => 30_000, 'messageBytes' => 1_048_576, 'messageNames' => 10_000, 'resultBytes' => 1_048_576, 'writeMilliseconds' => 10_000],
            get_object_vars(new Limits()),
        );
    }

    /** An application gives a budget to the call that it makes itself, and no Limits stand before that one. */
    #[Test]
    #[TestWith(['milliseconds', 0, 86_400_000])]
    #[TestWith(['resultBytes', 1, 1_073_741_824])]
    public function aBudgetHasARangeToo(string $limit, int $least, int $most): void
    {
        $budget = static fn(int $value): Budget => Budget::of(...[...['milliseconds' => 1_000, 'resultBytes' => 1_000], $limit => $value]);

        self::assertSame([$least === 0, false], [$budget($least)->isOver(), $budget($most)->isOver()]);

        foreach ([$least - 1, $most + 1, PHP_INT_MIN, PHP_INT_MAX] as $value) {
            try {
                $budget($value);
                self::fail("{$limit} takes {$value}");
            } catch (InvalidLimitException $refused) {
                self::assertSame([$limit, $least, $most], [$refused->limit, $refused->least, $refused->most]);
            }
        }
    }

    #[Test]
    public function aBudgetEnds(): void
    {
        $budget = Budget::of(milliseconds: 30, resultBytes: 7);

        self::assertFalse($budget->isOver());
        self::assertSame(7, $budget->resultBytes);
        self::assertGreaterThan(0, $budget->milliseconds());
        self::assertLessThanOrEqual(30, $budget->milliseconds());

        usleep(35_000);

        self::assertTrue($budget->isOver());
        self::assertSame(0, $budget->milliseconds());
    }

    #[Test]
    public function aLimitGivesTheBudgetOfOneCall(): void
    {
        $budget = new Limits(callMilliseconds: 60_000, resultBytes: 9)->budget();

        self::assertSame(9, $budget->resultBytes);
        self::assertEqualsWithDelta(60_000, $budget->milliseconds(), 1_000);
    }
}
