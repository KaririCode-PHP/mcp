<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

/**
 * What the server says of itself in each answer. A client shows it, and must
 * not decide anything by it.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\ValueObject\ServerInfo;
 *
 * $info = new ServerInfo(name: 'invoices', version: '1.4.0');
 *
 * assert($info->name === 'invoices' && $info->version === '1.4.0');
 * ```
 *
 * References: MCP 2026-07-28, Implementation.
 *
 * @experimental
 */
final readonly class ServerInfo
{
    public function __construct(
        public string $name,
        public string $version,
    ) {}
}
