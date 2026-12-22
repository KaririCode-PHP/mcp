<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Server;

use KaririCode\Contract\Logging\Logger;
use KaririCode\Contract\Logging\LogLevel;
use Stringable;

/**
 * Writes one line of JSON on standard error for each record.
 */
final class ErrorLog implements Logger
{
    public function getName(): string
    {
        return 'proof';
    }

    public function log(LogLevel $level, string|Stringable $message, array $context = []): void
    {
        self::write($level->getLevel(), $message, $context);
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function write(string $level, string|Stringable $message, array $context): void
    {
        error_log(json_encode([$level, (string) $message, $context], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function emergency(string|Stringable $message, array $context = []): void
    {
        self::write('emergency', $message, $context);
    }

    public function alert(string|Stringable $message, array $context = []): void
    {
        self::write('alert', $message, $context);
    }

    public function critical(string|Stringable $message, array $context = []): void
    {
        self::write('critical', $message, $context);
    }

    public function error(string|Stringable $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    public function warning(string|Stringable $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public function notice(string|Stringable $message, array $context = []): void
    {
        self::write('notice', $message, $context);
    }

    public function info(string|Stringable $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public function debug(string|Stringable $message, array $context = []): void
    {
        self::write('debug', $message, $context);
    }
}
