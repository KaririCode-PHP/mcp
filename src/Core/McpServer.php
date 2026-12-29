<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use Closure;
use KaririCode\Mcp\Core\Codec\Frames;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Protocol;
use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Core\Codec\StdioServer;
use KaririCode\Mcp\Exception\McpException;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\ServerInfo;
use Psr\Log\LoggerInterface;

/**
 * Serves the registered tools of an application over stdio, in the revision
 * 2026-07-28 of MCP, to the one client that started the process.
 *
 * Every call goes through the same steps, in this order: the tool exists for
 * this caller, the client sent what the tool needs, the rate, the arguments
 * in the input type, the authority over them, the time, the handler, and the
 * result in the output type. A step that refuses ends the call.
 *
 * After each request the host is asked whether the process can serve another
 * one. On a no, or a check that fails, the client reads "Internal error." and
 * the server ends: a transaction that stayed open, or a database that is gone,
 * ends with its connection, and the next process takes the call.
 *
 * Preconditions: Wire::claim() ran before anything was read or written; the
 * process runs under a supervisor (ADR-006), and is nothing but this server.
 *
 * Thread-safety: one server for one process, and one call at a time.
 *
 * Side effects: reads and writes the streams of the protocol until the client
 * ends them; writes to the log.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\RateLimitDecision;
 * use KaririCode\Contract\Resilience\RateLimiter;
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Authority;
 * use KaririCode\Mcp\Core\McpServer;
 * use KaririCode\Mcp\Core\ToolRegistry;
 * use KaririCode\Mcp\Core\Wire;
 * use KaririCode\Mcp\ValueObject\Access;
 * use KaririCode\Mcp\ValueObject\ServerInfo;
 * use Psr\Log\NullLogger;
 *
 * $rate = new class implements RateLimiter {
 *     public function attempt(string $key, int $cost = 1): RateLimitDecision
 *     {
 *         throw new LogicException('no call is made here');
 *     }
 *     public function peek(string $key): RateLimitDecision { return $this->attempt($key); }
 *     public function reset(string $key): void {}
 * };
 * $authority = new class implements Authority {
 *     public function allows(Identity $caller, string $tool, ?object $input = null): bool
 *     {
 *         return $tool === 'find_invoice';
 *     }
 * };
 * $access = new Access(static fn (): ?Identity => null, $authority, $rate);
 * $server = new McpServer(new ServerInfo('invoices', '1.0.0'), new ToolRegistry(), $access,
 *     new NullLogger(), healthy: static fn (): bool => true);
 *
 * [$input, $output] = [tmpfile(), tmpfile()];   // a real server uses Wire::claim()
 * fwrite($input, '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{'
 *     . '"io.modelcontextprotocol/protocolVersion":"2026-07-28",'
 *     . '"io.modelcontextprotocol/clientCapabilities":{}}}}' . "\n");
 * rewind($input);
 * $server->serve(Wire::of($input, $output));
 *
 * assert(str_contains((string) stream_get_contents($output, offset: 0), '"name":"invoices"'));
 * ```
 *
 * References: KC-AI-007; MCP 2026-07-28, stdio transport; ADR-001, ADR-006.
 *
 * @experimental
 */
final readonly class McpServer
{
    /**
     * @param Closure(): bool $healthy whether this process can serve another message
     */
    public function __construct(
        private ServerInfo $info,
        private ToolRegistry $tools,
        private Access $access,
        private LoggerInterface $log,
        private Closure $healthy,
        private Limits $limits = new Limits(),
    ) {}

    /**
     * Returns when the client ended its input and has every answer, when it
     * stopped reading, or when the host said that the process is not healthy.
     *
     * @throws McpException when its supervisor is gone, or is of another version of this package
     */
    public function serve(Wire $wire): void
    {
        $pulse = Pulse::toSupervisor();

        if (!$pulse->isWatched()) {
            $this->log->warning('MCP server without a supervisor', ['reason' => 'nothing ends a call that hangs, and nothing limits memory, writing or child processes']);
        }

        $this->over(new Frames(input: $wire->input, output: $wire->output, limit: $this->limits->messageBytes, writeMilliseconds: $this->limits->writeMilliseconds))->run($this->healthy, $pulse);
    }

    private function over(Frames $frames): StdioServer
    {
        return new StdioServer(
            frames: $frames,
            protocol: new Protocol(
                tools: new GuardedTools(tools: $this->tools, access: $this->access, log: $this->log, limits: $this->limits),
                log: $this->log,
                name: $this->info->name,
                version: $this->info->version,
                extensions: [Operation::EXTENSION],
            ),
            log: $this->log,
            reader: new MessageReader($this->limits->messageNames),
        );
    }
}
