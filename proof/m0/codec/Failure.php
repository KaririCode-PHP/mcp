<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The answer to a message that was refused. A refusal is an expected
 * outcome, so it is returned, not thrown. The id is null when it could not
 * be read, and the message then has no id at all: MCP does not allow the
 * null of JSON-RPC 2.0.
 */
final readonly class Failure
{
    private function __construct(
        public int|string|null $id,
        public ErrorCode $code,
        public string $message,
        public ?JsonObject $data = null,
    ) {}

    public static function parseError(): self
    {
        return new self(id: null, code: ErrorCode::ParseError, message: 'Parse error.');
    }

    public static function tooLong(int $limit): self
    {
        return new self(id: null, code: ErrorCode::InvalidRequest, message: "Invalid Request: a message has at most {$limit} bytes.");
    }

    public static function ambiguous(int|string|null $id, int $offset): self
    {
        return new self(id: $id, code: ErrorCode::InvalidRequest, message: "Invalid Request: a repeated name or a number that would change, at byte {$offset}.");
    }

    public static function invalidRequest(int|string|null $id, string $rule): self
    {
        return new self(id: $id, code: ErrorCode::InvalidRequest, message: "Invalid Request: {$rule}.");
    }

    public static function invalidParams(int|string $id, string $rule): self
    {
        return new self(id: $id, code: ErrorCode::InvalidParams, message: "Invalid params: {$rule}.");
    }

    public static function unknownTool(int|string $id): self
    {
        return new self(id: $id, code: ErrorCode::InvalidParams, message: 'Unknown tool.');
    }

    public static function methodNotFound(int|string $id): self
    {
        return new self(id: $id, code: ErrorCode::MethodNotFound, message: 'Method not found.');
    }

    public static function internal(int|string $id): self
    {
        return new self(id: $id, code: ErrorCode::InternalError, message: 'Internal error.');
    }

    public static function unsupportedVersion(int|string $id, string $requested, string $supported): self
    {
        return new self(
            id: $id,
            code: ErrorCode::UnsupportedProtocolVersion,
            message: 'Unsupported protocol version.',
            data: new JsonObject(['supported' => [$supported], 'requested' => $requested]),
        );
    }

    /**
     * @param non-empty-list<string> $capabilities
     */
    public static function missingCapabilities(int|string $id, array $capabilities): self
    {
        return new self(
            id: $id,
            code: ErrorCode::MissingRequiredClientCapability,
            message: 'Missing required client capability.',
            data: new JsonObject(['requiredCapabilities' => new JsonObject(array_fill_keys($capabilities, new JsonObject()))]),
        );
    }
}
