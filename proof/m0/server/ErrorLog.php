<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Server;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Writes one line of JSON on standard error for each record.
 */
final class ErrorLog extends AbstractLogger
{
    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        error_log(json_encode([$level, (string) $message, $context], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
