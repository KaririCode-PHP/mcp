<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Exception\UnencodableDataException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * Writes one message as one line of JSON, without the line break.
 * CanonicalJson keeps {} apart from [], escapes every line break, and
 * refuses what another reader would change: an integer that a double does
 * not keep, INF, NAN and text that is not UTF-8.
 *
 * @internal
 */
final readonly class MessageWriter
{
    /**
     * @throws UnencodableDataException when the message holds a value that JSON cannot carry unchanged
     */
    public function write(Success|Failure|Progress $message): string
    {
        return match (true) {
            $message instanceof Success => '{"jsonrpc":"2.0","id":' . self::id($message->id) . ',"result":' . CanonicalJson::of($message->result) . '}',
            $message instanceof Failure => self::failure($message),
            default => '{"jsonrpc":"2.0","method":"notifications/progress","params":{"progressToken":' . self::id($message->token) . ",\"progress\":{$message->done},\"total\":{$message->total}}}",
        };
    }

    private static function failure(Failure $failure): string
    {
        $error = ['code' => $failure->code->value, 'message' => $failure->message];
        $data = $failure->data === null ? [] : ['data' => $failure->data];
        $id = $failure->id === null ? '' : '"id":' . self::id($failure->id) . ',';

        return '{"jsonrpc":"2.0",' . $id . '"error":' . CanonicalJson::of(new JsonObject([...$error, ...$data])) . '}';
    }

    /**
     * An id or a progress token. An integer is written digit by digit: it has
     * to come back as it was sent, even one that a double would round.
     */
    private static function id(int|string $id): string
    {
        return is_int($id) ? (string) $id : CanonicalJson::of($id);
    }
}
