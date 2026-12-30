<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Enum;

/**
 * The error codes this server sends: those of JSON-RPC 2.0 and the two that
 * MCP 2026-07-28 defines for any transport. The range -32020 to -32099
 * belongs to the MCP specification, so no other code of it may be sent.
 *
 * @internal
 */
enum RpcErrorCode: int
{
    case ParseError = -32_700;
    case InvalidRequest = -32_600;
    case MethodNotFound = -32_601;
    case InvalidParams = -32_602;
    case InternalError = -32_603;
    case MissingRequiredClientCapability = -32_021;
    case UnsupportedProtocolVersion = -32_022;
}
