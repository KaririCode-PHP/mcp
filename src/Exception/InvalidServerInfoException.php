<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A server whose name or version no client can read. Both are in each answer,
 * so none could leave. The server does not start with such a text.
 *
 * One final class per failure (KaririCode Specification 4.11.1 §8.4): code
 * MCP_5603. Its private constructor fixes the code, and each named constructor
 * states one rule.
 *
 * Preconditions: built only by its named constructors.
 *
 * Thread-safety: an exception, created for each failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Exception\InvalidServerInfoException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\ValueObject\ServerInfo;
 *
 * try {
 *     new ServerInfo(name: 'invoices', version: '');
 * } catch (InvalidServerInfoException $refused) {
 *     assert($refused->errorCode === McpCode::InvalidServerInfo);
 *     assert($refused->member === 'version');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: MCP 2026-07-28, Implementation.
 *
 * @experimental
 */
final class InvalidServerInfoException extends ConfigurationException implements McpException
{
    private function __construct(
        /** Which of the two it is, `name` or `version`. */
        public readonly string $member,
    ) {
        parent::__construct(errorCode: McpCode::InvalidServerInfo, message: 'The name and the version of a server are texts in UTF-8, and neither is empty.');
    }

    public static function unreadable(string $member): self
    {
        return new self($member);
    }
}
