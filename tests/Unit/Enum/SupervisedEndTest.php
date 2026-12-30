<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Enum;

use KaririCode\Mcp\Enum\SupervisedEnd;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SupervisedEndTest extends TestCase
{
    #[Test]
    #[TestWith([SupervisedEnd::Time, 'time'])]
    #[TestWith([SupervisedEnd::Memory, 'memory'])]
    #[TestWith([SupervisedEnd::Writing, 'writing'])]
    #[TestWith([SupervisedEnd::Processes, 'child processes'])]
    public function aLimitIsNamed(SupervisedEnd $end, string $limit): void
    {
        self::assertSame("the server passed its limit of {$limit}, so it was ended with all that it started", $end->reason());
    }

    /** Whoever reads the log of the host has to know what to do next, so no two ends read alike. */
    #[Test]
    public function eachEndButTheNormalOneHasAReasonOfItsOwn(): void
    {
        self::assertNull(SupervisedEnd::Finished->reason());

        $reasons = array_map(static fn(SupervisedEnd $end): ?string => $end->reason(), array_filter(SupervisedEnd::cases(), static fn(SupervisedEnd $end): bool => $end !== SupervisedEnd::Finished));

        self::assertNotContains(null, $reasons);
        self::assertSame(array_unique($reasons), $reasons);
    }
}
