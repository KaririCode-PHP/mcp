<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * What every request of 2026-07-28 says about itself in params._meta. There
 * is no handshake, so nothing is taken from an earlier request.
 */
final readonly class RequestMeta
{
    private const string PREFIX = 'io.modelcontextprotocol/';

    private function __construct(
        public string $version,
        public JsonObject $capabilities,
        public int|string|null $progressToken,
    ) {}

    /**
     * @return self|string the metadata, or the rule that it breaks
     */
    public static function of(JsonObject $params): self|string
    {
        $meta = $params->members['_meta'] ?? null;

        if (!$meta instanceof JsonObject) {
            return '_meta is missing';
        }

        $version = $meta->members[self::PREFIX . 'protocolVersion'] ?? null;
        $capabilities = $meta->members[self::PREFIX . 'clientCapabilities'] ?? null;
        $token = MessageReader::id($meta->members['progressToken'] ?? null);

        return match (true) {
            !is_string($version) => 'protocolVersion is not a string',
            !$capabilities instanceof JsonObject => 'clientCapabilities is not an object',
            array_key_exists(self::PREFIX . 'clientInfo', $meta->members) && !self::isImplementation($meta->members[self::PREFIX . 'clientInfo']) => 'clientInfo needs a name and a version',
            array_key_exists('progressToken', $meta->members) && $token === null => 'progressToken is not a string or an integer',
            default => new self(version: $version, capabilities: $capabilities, progressToken: $token),
        };
    }

    private static function isImplementation(mixed $value): bool
    {
        return $value instanceof JsonObject
            && is_string($value->members['name'] ?? null)
            && is_string($value->members['version'] ?? null);
    }
}
