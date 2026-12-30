<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;
use Override;

/**
 * The codes of block MCP 5600–5699 in the registry of kariricode/exception.
 * 5600–5619 are what the application registered; 5620–5639 a value or a
 * result that does not fit; 5640–5659 the streams of the process; 5660–5679
 * the key of an operation; 5680–5699 the supervisor. A code is never
 * renumbered or used again.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Exception\InvalidToolException;
 * use KaririCode\Mcp\Exception\McpCode;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 *
 * try {
 *     new ToolInfo('find_invoice', ' ');
 * } catch (InvalidToolException $refused) {
 *     assert($refused->errorCode === McpCode::InvalidTool && $refused->getCode() === 5600);
 * }
 * assert(isset($refused) && McpCode::prefix() === 'MCP');
 * ```
 *
 * References: kariricode/exception, CODE-BLOCKS.md.
 *
 * @experimental
 */
enum McpCode: int implements ErrorCode
{
    case InvalidTool = 5600;
    case UnsupportedType = 5601;
    case InvalidLimit = 5602;
    case InvalidServerInfo = 5603;
    case RefusedValue = 5620;
    case InvalidResult = 5621;
    case StreamsTaken = 5640;
    case KeyNotKept = 5660;
    case OperationRefused = 5661;
    case Supervision = 5680;

    #[Override]
    public static function prefix(): string
    {
        return 'MCP';
    }

    #[Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(5600, 5699);
    }
}
