<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Enum;

use KaririCode\Mcp\Enum\CallOutcome;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CallOutcomeTest extends TestCase
{
    #[Test]
    public function eachOneHasATextOfItsOwn(): void
    {
        $texts = array_map(static fn(CallOutcome $outcome): string => $outcome->text(), CallOutcome::cases());

        self::assertSame($texts, array_unique($texts));
        self::assertNotContains('', $texts);
    }

    #[Test]
    public function threeOfThemSayWhatIsUnderTheKey(): void
    {
        $states = array_filter(array_map(static fn(CallOutcome $outcome): ?string => $outcome->state(), CallOutcome::cases()), static fn(?string $state): bool => $state !== null);

        self::assertSame(['already_ran', 'unknown', 'conflict'], array_values($states));
    }
}
