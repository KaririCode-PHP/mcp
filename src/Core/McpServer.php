<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use Closure;
use KaririCode\Mcp\Core\Codec\Frames;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Protocol;
use KaririCode\Mcp\Core\Codec\Pulse;
use KaririCode\Mcp\Core\Codec\StdioServer;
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
 *     $healthy = static fn(): bool => !$pdo->inTransaction() && $pdo->query('SELECT 1') !== false;
 *     new McpServer(new ServerInfo('invoices', '1.0.0'), $tools, $access, $log, $healthy)->serve($wire);
 *
 * References: KC-AI-007; MCP 2026-07-28, stdio transport; ADR-001, ADR-006.
 *
 * @api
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
