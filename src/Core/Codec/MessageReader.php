<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * Reads one line of the client. StrictJsonReader refuses what two parsers
 * could read as two messages: a repeated name, and a number that PHP would
 * change. A line that it refuses is not read again by a laxer parser, not
 * even for its id: what that parser finds can be the id of another request.
 *
 * @internal
 */
final class MessageReader
{
    /** Objects and arrays nested in a message, the message being level 1. */
    public const int MAX_DEPTH = 64;

    /**
     * A name of an object: a text with a colon behind it. Any other text is
     * skipped whole, closed or not, so that no quote inside it is looked at
     * again and the time grows with the length of the line alone.
     */
    private const string NAME = '/"(?:[^"\\\\]++|\\\\.)*+(?:"\s*+:|"(*SKIP)(*FAIL)|(*SKIP)(*FAIL))/s';

    /**
     * @param int $names the names that one message can have
     */
    public function __construct(private readonly int $names = 10_000) {}

    /**
     * The message, the answer to a line that holds none, or null for what is
     * never answered: a blank line, a notification that is malformed, and a
     * response, which this revision does not let a client send.
     */
    public function read(string $line): Request|Notification|Failure|null
    {
        if (trim($line, " \t\r\n") === '') {
            return null;
        }

        if (!self::hasFewNames($line, $this->names)) {
            return Failure::tooManyNames($this->names);
        }

        try {
            $message = StrictJsonReader::read(json: $line, depth: self::MAX_DEPTH, format: 'json-rpc');
        } catch (MalformedPayloadException $malformed) {
            return $malformed->offset === null ? Failure::parseError() : Failure::ambiguous($malformed->offset);
        }

        return $message instanceof JsonObject
            ? self::message($message->members)
            : Failure::invalidRequest(id: null, rule: 'a message is one JSON object');
    }

    /**
     * The value as the id of a request or the token of its progress, or null
     * when it is neither. StrictJsonReader gives an int only for an integer
     * of 64 bits in plain digits. A number with a fraction or an exponent
     * comes back as the nearest float, which can be the id of another
     * request, so no float is an id. That leaves out 1.0 too, which the
     * schema takes as an integer.
     */
    public static function id(mixed $value): int|string|null
    {
        return is_int($value) || is_string($value) ? $value : null;
    }

    /**
     * Whether the line is worth reading. Names that collide in a PHP array
     * cost time with the square of their number, whatever their bytes are.
     * Colons are counted first: a name needs one, and most lines have few.
     */
    private static function hasFewNames(string $line, int $names): bool
    {
        if (substr_count($line, ':') <= $names) {
            return true;
        }

        $found = preg_match_all(self::NAME, $line);

        return $found !== false && $found <= $names;
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function message(array $members): Request|Notification|Failure|null
    {
        if (!array_key_exists('id', $members) && is_string($members['method'] ?? null)) {
            return self::notification($members);
        }

        if (!array_key_exists('method', $members) && (array_key_exists('result', $members) || array_key_exists('error', $members))) {
            return null;
        }

        $id = self::id($members['id'] ?? null);

        return $id === null
            ? Failure::invalidRequest(id: null, rule: 'id is not a string or a 64-bit integer in plain digits')
            : self::request($id, $members);
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private static function request(int|string $id, array $members): Request|Failure
    {
        /** @var mixed $method Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $method = $members['method'] ?? null;
        /** @var mixed $params Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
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
        /** @var mixed $method Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $method = $members['method'] ?? null;
        /** @var mixed $params Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $params = array_key_exists('params', $members) ? $members['params'] : new JsonObject();

        return ($members['jsonrpc'] ?? null) === '2.0' && is_string($method) && $params instanceof JsonObject
            ? new Notification($method, $params)
            : null;
    }
}
