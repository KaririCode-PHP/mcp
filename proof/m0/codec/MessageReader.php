<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * Reads one line of the client. StrictJsonReader refuses what two parsers
 * could read as two messages: a repeated name, and a number that PHP would
 * change.
 */
final class MessageReader
{
    /** Objects and arrays nested in a message, the message being level 1. */
    public const int MAX_DEPTH = 64;

    /** Up to here, a float with no fraction is one integer and no other. */
    private const float LARGEST_EXACT = 9_007_199_254_740_992.0;

    /**
     * The message, the answer to a line that holds none, or null for what is
     * never answered: a blank line, a notification that is malformed, and a
     * response, which this revision does not let a client send.
     */
    public function read(string $line): Request|Notification|Failure|null
    {
        if (trim($line) === '') {
            return null;
        }

        try {
            $message = StrictJsonReader::read(json: $line, depth: self::MAX_DEPTH, format: 'json-rpc');
        } catch (MalformedPayloadException $malformed) {
            return $malformed->offset === null ? Failure::parseError() : self::ambiguous($line, $malformed->offset);
        }

        return $message instanceof JsonObject
            ? self::message($message->members)
            : Failure::invalidRequest(id: null, rule: 'a message is one JSON object');
    }

    /**
     * The value as a JSON-RPC id, or null when it cannot be one. The schema
     * says "integer", and JSON writes the integer 1 also as 1.0.
     */
    public static function id(mixed $value): int|string|null
    {
        return match (true) {
            is_int($value), is_string($value) => $value,
            is_float($value) && abs($value) <= self::LARGEST_EXACT && floor($value) === $value => (int) $value,
            default => null,
        };
    }

    /**
     * Refuses text that is JSON but not one message. json_decode() reads such
     * text, and here only the id is taken from it, so that the client learns
     * which request was refused.
     */
    private static function ambiguous(string $line, int $offset): ?Failure
    {
        $members = json_decode(json: $line, associative: true);

        return is_array($members) && self::isNotification($members)
            ? null
            : Failure::ambiguous(id: is_array($members) ? self::id($members['id'] ?? null) : null, offset: $offset);
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function message(array $members): Request|Notification|Failure|null
    {
        if (self::isNotification($members)) {
            return self::notification($members);
        }

        if (!array_key_exists('method', $members) && (array_key_exists('result', $members) || array_key_exists('error', $members))) {
            return null;
        }

        $id = self::id($members['id'] ?? null);

        return $id === null
            ? Failure::invalidRequest(id: null, rule: 'id is not a string or an integer')
            : self::request($id, $members);
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function request(int|string $id, array $members): Request|Failure
    {
        $method = $members['method'] ?? null;
        $params = array_key_exists('params', $members) ? $members['params'] : new JsonObject();

        return match (true) {
            ($members['jsonrpc'] ?? null) !== '2.0' => Failure::invalidRequest($id, 'jsonrpc is not "2.0"'),
            !is_string($method) => Failure::invalidRequest($id, 'method is not a string'),
            !$params instanceof JsonObject => Failure::invalidParams($id, 'params is not an object'),
            default => new Request(id: $id, method: $method, params: $params),
        };
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function notification(array $members): ?Notification
    {
        $method = $members['method'] ?? null;
        $params = array_key_exists('params', $members) ? $members['params'] : new JsonObject();

        return ($members['jsonrpc'] ?? null) === '2.0' && is_string($method) && $params instanceof JsonObject
            ? new Notification($method, $params)
            : null;
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function isNotification(array $members): bool
    {
        return !array_key_exists('id', $members) && is_string($members['method'] ?? null);
    }
}
