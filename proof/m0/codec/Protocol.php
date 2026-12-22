<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\ValueObject\JsonObject;
use Throwable;

/**
 * Answers the requests of MCP 2026-07-28 for a server that has tools and
 * nothing else. It keeps no state: the same request always gets the same
 * answer from it.
 */
final readonly class Protocol
{
    public const string REVISION = '2026-07-28';

    public function __construct(
        private ToolSet $tools,
        private string $name,
        private string $version,
    ) {}

    public function answer(Request $request, Channel $channel): Success|Failure
    {
        $meta = RequestMeta::of($request);

        return $meta instanceof Failure ? $meta : match ($request->method) {
            'server/discover' => $this->cacheable($request, ['supportedVersions' => [self::REVISION], 'capabilities' => new JsonObject(['tools' => new JsonObject()])]),
            'tools/list' => array_key_exists('cursor', $request->params->members)
                ? Failure::invalidParams($request->id, 'unknown cursor')
                : $this->cacheable($request, ['tools' => $this->tools->definitions()]),
            'tools/call' => $this->call(request: $request, meta: $meta, channel: $channel),
            default => Failure::methodNotFound($request->id),
        };
    }

    private function call(Request $request, RequestMeta $meta, Channel $channel): Success|Failure
    {
        $params = CallParams::of($request);

        if ($params instanceof Failure) {
            return $params;
        }

        if (!$this->tools->has($params->name)) {
            return Failure::unknownTool($request->id);
        }

        $missing = array_values(array_filter($this->tools->requires($params->name), static fn(string $capability): bool => !$meta->declares($capability)));

        return $missing === []
            ? $this->run(request: $request, name: $params->name, call: new Call(arguments: $params->arguments, channel: $channel, progressToken: $meta->progressToken))
            : Failure::missingCapabilities($request->id, $missing);
    }

    /**
     * Runs the tool. What it throws goes to standard error by its class and
     * place only: a message can hold data of the tool.
     */
    private function run(Request $request, string $name, Call $call): Success|Failure
    {
        try {
            return $this->success($request, $this->tools->call($name, $call)->members);
        } catch (Throwable $thrown) {
            error_log(sprintf('%s in %s:%d', $thrown::class, basename($thrown->getFile()), $thrown->getLine()));

            return Failure::internal($request->id);
        }
    }

    /**
     * A result with the two hints that a cacheable one must have. Private and
     * already stale is the default until a policy proves that sharing is safe.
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
        return new Success($request->id, new JsonObject([
            ...$members,
            'resultType' => 'complete',
            '_meta' => new JsonObject(['io.modelcontextprotocol/serverInfo' => new JsonObject(['name' => $this->name, 'version' => $this->version])]),
        ]));
    }
}
