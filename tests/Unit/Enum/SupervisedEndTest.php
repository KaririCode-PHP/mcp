<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Enum;

use KaririCode\Mcp\Enum\SupervisedEnd;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SupervisedEndTest extends TestCase
{
    #[Test]
    public function fourOfThemAreALimit(): void
    {
        $limits = array_filter(SupervisedEnd::cases(), static fn(SupervisedEnd $end): bool => $end->isLimit());

        self::assertSame([SupervisedEnd::Time, SupervisedEnd::Memory, SupervisedEnd::Writing, SupervisedEnd::Processes], array_values($limits));
    }
}
