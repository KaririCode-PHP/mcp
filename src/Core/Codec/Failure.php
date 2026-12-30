<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Mcp\Enum\RpcErrorCode;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The answer to a message that was refused. A refusal is an expected
 * outcome, so it is returned, not thrown. The id is null when it could not
 * be read for certain, and the answer then has no id at all: MCP does not
 * allow the null of JSON-RPC 2.0.
 *
 * @internal
 */
final readonly class Failure
{
    private function __construct(
        public int|string|null $id,
        public RpcErrorCode $code,
        public string $message,
        public ?JsonObject $data = null,
    ) {}

    public static function parseError(): self
    {
        return new self(id: null, code: RpcErrorCode::ParseError, message: 'Parse error.');
    }

    public static function tooLong(int $limit): self
    {
        return new self(id: null, code: RpcErrorCode::InvalidRequest, message: "Invalid Request: a message has at most {$limit} bytes.");
    }

    public static function tooManyNames(int $limit): self
    {
        return new self(id: null, code: RpcErrorCode::InvalidRequest, message: "Invalid Request: a message has at most {$limit} names.");
    }

    public static function ambiguous(int $offset): self
    {
        return new self(id: null, code: RpcErrorCode::InvalidRequest, message: "Invalid Request: a repeated name or a number that would change, at byte {$offset}.");
    }

    public static function invalidRequest(int|string|null $id, string $rule): self
    {
        return new self(id: $id, code: RpcErrorCode::InvalidRequest, message: "Invalid Request: {$rule}.");
    }

    public static function invalidParams(int|string $id, string $rule): self
    {
        return new self(id: $id, code: RpcErrorCode::InvalidParams, message: "Invalid params: {$rule}.");
    }

    public static function unknownTool(int|string $id): self
    {
        return new self(id: $id, code: RpcErrorCode::InvalidParams, message: 'Unknown tool.');
    }

    public static function methodNotFound(int|string $id): self
    {
        return new self(id: $id, code: RpcErrorCode::MethodNotFound, message: 'Method not found.');
    }

    public static function internal(int|string|null $id): self
    {
        return new self(id: $id, code: RpcErrorCode::InternalError, message: 'Internal error.');
    }

    public static function unsupportedVersion(int|string $id, string $requested, string $supported): self
    {
        return new self(
            id: $id,
            code: RpcErrorCode::UnsupportedProtocolVersion,
            message: 'Unsupported protocol version.',
            data: new JsonObject(['supported' => [$supported], 'requested' => $requested]),
        );
    }

    public static function missingCapabilities(int|string $id, JsonObject $capabilities): self
    {
        return new self(
            id: $id,
            code: RpcErrorCode::MissingRequiredClientCapability,
            message: 'Missing required client capability.',
            data: new JsonObject(['requiredCapabilities' => $capabilities]),
        );
    }
}
