<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use KaririCode\Mcp\Exception\InvalidServerInfoException;

/**
 * What the server says of itself in each answer. A client shows it, and must
 * not decide anything by it.
 *
 * Preconditions: both are texts in UTF-8, and neither is empty.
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
    /** A valid UTF-8 text with something to see in it. */
    private const string TEXT = '/\S/u';

    /**
     * @throws InvalidServerInfoException
     */
    public function __construct(
        public string $name,
        public string $version,
    ) {
        foreach (['name' => $name, 'version' => $version] as $member => $text) {
            if (preg_match(self::TEXT, $text) !== 1) {
                throw InvalidServerInfoException::unreadable($member);
            }
        }
    }
}
