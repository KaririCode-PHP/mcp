<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * Fixed-width private control records, independent of MCP framing.
 *
 * @internal
 */
final readonly class EpochRecord
{
    public const int SIZE = 12;
    public const int MAX = 9_999_999_999;

    public static function of(string $kind, int $epoch): string
    {
        return sprintf('1%s%010d', $kind, $epoch);
    }
}
