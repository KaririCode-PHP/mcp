<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Serializer\ValueObject\JsonObject;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers the requests of MCP 2026-07-28 for a server that has tools and
 * nothing else. It keeps no state: what a request gets never depends on the
 * ones before it.
 *
 * @internal
 */
final readonly class Protocol
{
    public const string REVISION = '2026-07-28';

    /**
     * @param list<string> $extensions the extensions that the server supports
     */
    public function __construct(
        private ToolSet $tools,
        private LoggerInterface $log,
        private string $name,
        private string $version,
        private array $extensions = [],
    ) {}

    /**
     * The answer to a request, or to a message that the reader refused.
     *
     * What fails here is written to the log by its class and place only: a
     * message can hold data of the tool. The rule that a result broke has
     * none. The trace leads to the record of the call. The client reads
     * "Internal error." When this record cannot be written either, the
     * exception of the log ends the server.
     */
    public function answer(Request|Failure $message, Connection $connection): Success|Failure
    {
        $meta = null;

        try {
            if ($message instanceof Failure) {
                return $this->refuse($message);
            }

            $meta = RequestMeta::of($message);

            return $meta instanceof Failure ? $this->refuse($meta) : $this->served(request: $message, meta: $meta, connection: $connection);
        } catch (Throwable $thrown) {
            $this->log->error('MCP request failed', [
                'exception' => $thrown::class,
                'at' => basename($thrown->getFile()) . ':' . $thrown->getLine(),
                'rule' => $thrown instanceof InvalidResultException ? $thrown->violation?->message : null,
                'trace' => $meta instanceof RequestMeta ? $meta->trace : null,
            ]);

            return Failure::internal($message->id);
        }
    }

    /**
     * Refuses a message whose call did not begin, and leaves one record of it. The text of a Failure is one of this library,
     * so only the trace is of the client. Most messages end here before anybody asks for the person: the record names none.
     */
    private function refuse(Failure $failure, ?RequestMeta $meta = null): Failure
    {
        $this->log->notice('MCP message refused', ['code' => $failure->code->value, 'reason' => $failure->message, 'trace' => $meta?->trace]);

        return $failure;
    }

    private function served(Request $request, RequestMeta $meta, Connection $connection): Success|Failure
    {
        return match ($request->method) {
            'server/discover' => $this->cacheable($request, ['supportedVersions' => [self::REVISION], 'capabilities' => $this->capabilities()]),
            'tools/list' => array_key_exists('cursor', $request->params->members)
                ? $this->refuse(Failure::invalidParams($request->id, 'unknown cursor'), $meta)
                : $this->cacheable($request, ['tools' => $this->tools->definitions()]),
            'tools/call' => $this->call(request: $request, meta: $meta, connection: $connection),
            default => $this->refuse(Failure::methodNotFound($request->id), $meta),
        };
    }

    private function capabilities(): JsonObject
    {
        $tools = ['tools' => new JsonObject()];

        return new JsonObject($this->extensions === [] ? $tools : [...$tools, 'extensions' => self::named($this->extensions)]);
    }

    /**
     * Whether the caller has the tool comes first. Whoever may not use it
     * learns nothing else about it, not even that it needs a key.
     */
    private function call(Request $request, RequestMeta $meta, Connection $connection): Success|Failure
    {
        $params = CallParams::of($request);

        if ($params instanceof Failure) {
            return $this->refuse($params, $meta);
        }

        if (!$this->tools->has($params->name, $meta->trace)) {
            return Failure::unknownTool($request->id);
        }

        $refusal = $this->lacks(request: $request, tool: $params->name, meta: $meta);

        if ($refusal !== null) {
            return $this->refuse($refusal, $meta);
        }

        $call = new Call(arguments: $params->arguments, meta: $meta, connection: $connection);

        try {
            $result = $this->tools->call($params->name, $call);
        } finally {
            $call->end();
        }

        return $result === null ? Failure::unknownTool($request->id) : $this->success($request, $result->members);
    }

    /**
     * What the client has to declare or send, and did not.
     */
    private function lacks(Request $request, string $tool, RequestMeta $meta): ?Failure
    {
        $missing = array_values(array_filter($this->tools->requires($tool), static fn(string $capability): bool => !$meta->declares($capability)));
        $changes = $this->tools->changes($tool);

        return match (true) {
            $missing !== [] => Failure::missingCapabilities($request->id, self::named($missing)),
            $changes && !$meta->declaresExtension(Operation::EXTENSION) => Failure::missingCapabilities($request->id, new JsonObject(['extensions' => self::named([Operation::EXTENSION])])),
            $changes && $meta->key === null => Failure::invalidParams($request->id, '_meta.' . Operation::KEY_NAME . ' is not a text of 16 to 255 letters, digits, "-", ".", "_" or "~"'),
            default => null,
        };
    }

    /**
     * @param list<string> $names
     */
    private static function named(array $names): JsonObject
    {
        return new JsonObject(array_fill_keys($names, new JsonObject()));
    }

    /**
     * A result with the two hints that a cacheable one must have. Private and
     * already stale: the list depends on what the caller may do now.
     *
     * @param array<string, mixed> $members
     */
    private function cacheable(Request $request, array $members): Success
    {
        return $this->success($request, [...$members, 'ttlMs' => 0, 'cacheScope' => 'private']);
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private function success(Request $request, array $members): Success
    {
        /** @var mixed $meta Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $meta = $members['_meta'] ?? null;
        $info = ['io.modelcontextprotocol/serverInfo' => new JsonObject(['name' => $this->name, 'version' => $this->version])];

        return new Success($request->id, new JsonObject([
            ...$members,
            'resultType' => 'complete',
            '_meta' => new JsonObject($meta instanceof JsonObject ? [...$meta->members, ...$info] : $info),
        ]));
    }
}
