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
        private JsonObject $capabilities,
        public int|string|null $progressToken,
    ) {}

    /**
     * Another revision is refused before the other members are looked at:
     * their shapes are those of this one.
     *
     * @return self|Failure the metadata, or the answer that refuses the request
     */
    public static function of(Request $request): self|Failure
    {
        $meta = $request->params->members['_meta'] ?? null;

        if (!$meta instanceof JsonObject) {
            return self::refused($request, 'params has no _meta object');
        }

        $version = $meta->members[self::PREFIX . 'protocolVersion'] ?? null;

        return match ($version) {
            Protocol::REVISION => self::ofThisRevision($request, $meta),
            default => is_string($version)
                ? Failure::unsupportedVersion(id: $request->id, requested: $version, supported: Protocol::REVISION)
                : self::refused($request, '_meta.' . self::PREFIX . 'protocolVersion is not a string'),
        };
    }

    /**
     * Whether the client declared the capability. Its name alone declares
     * nothing: every capability is an object.
     */
    public function declares(string $capability): bool
    {
        return ($this->capabilities->members[$capability] ?? null) instanceof JsonObject;
    }

    private static function ofThisRevision(Request $request, JsonObject $meta): self|Failure
    {
        $capabilities = $meta->members[self::PREFIX . 'clientCapabilities'] ?? null;
        $token = MessageReader::id($meta->members['progressToken'] ?? null);

        if (!$capabilities instanceof JsonObject) {
            return self::refused($request, '_meta.' . self::PREFIX . 'clientCapabilities is not an object');
        }

        if ($token === null && array_key_exists('progressToken', $meta->members)) {
            return self::refused($request, '_meta.progressToken is not a string or a 64-bit integer in plain digits');
        }

        $broken = self::shape()->broken($meta, '_meta');

        return $broken === null ? new self(capabilities: $capabilities, progressToken: $token) : self::refused($request, $broken);
    }

    /**
     * What the schema says of the members that this server does not use, or
     * uses only in part. check.py compares it with the schema.
     */
    private static function shape(): Shape
    {
        $any = Shape::object();
        $text = Shape::text();
        $icon = Shape::object(
            members: ['src' => $text, 'mimeType' => $text, 'sizes' => Shape::listOf($text), 'theme' => Shape::oneOf('dark', 'light')],
            required: ['src'],
        );

        return Shape::object([
            self::PREFIX . 'clientCapabilities' => Shape::object([
                'elicitation' => Shape::object(['form' => $any, 'url' => $any]),
                'experimental' => Shape::object(others: $any),
                'extensions' => Shape::object(others: $any),
                'roots' => $any,
                'sampling' => Shape::object(['context' => $any, 'tools' => $any]),
            ]),
            self::PREFIX . 'clientInfo' => Shape::object(
                members: ['name' => $text, 'version' => $text, 'title' => $text, 'description' => $text, 'websiteUrl' => $text, 'icons' => Shape::listOf($icon)],
                required: ['name', 'version'],
            ),
            self::PREFIX . 'logLevel' => Shape::oneOf('debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'),
        ]);
    }

    private static function refused(Request $request, string $rule): Failure
    {
        return Failure::invalidParams($request->id, $rule . '; this server speaks ' . Protocol::REVISION);
    }
}
