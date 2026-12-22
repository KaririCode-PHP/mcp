<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Logging\Logger;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\ToolSet;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;
use Throwable;

/**
 * The registered tools as one caller sees them. A tool that the caller may not
 * use does not exist for it: the list leaves it out, and a call to it reads
 * like a call to a name that was never registered. The list is a help for the
 * client and not a control, so each call is decided again.
 *
 * Preconditions: the host stored the identity of the caller in the context.
 *
 * Thread-safety: one call runs at a time.
 *
 * Side effects: those of the tool; one line in the log for each call, with
 * labels of a closed set and nothing that the client sent.
 *
 * Example:
 *
 *     new Protocol(tools: new GuardedTools($registry, $access, $log, new Limits()), log: $log, name: 'invoices', version: '1.0.0');
 *
 * References: KC-AI-007-R02, R04, R07, R09, R12.
 *
 * @internal
 */
final readonly class GuardedTools implements ToolSet
{
    public function __construct(
        private ToolRegistry $tools,
        private Access $access,
        private Logger $log,
        private Limits $limits,
    ) {}

    #[Override]
    public function definitions(): array
    {
        $visible = array_filter($this->tools->all(), fn(Tool $tool): bool => $this->visible($tool->name) !== null);

        return array_values(array_map(static fn(Tool $tool): JsonObject => $tool->definition, $visible));
    }

    #[Override]
    public function has(string $name): bool
    {
        return $this->visible($name) !== null;
    }

    #[Override]
    public function requires(string $name): array
    {
        return [];
    }

    #[Override]
    public function changes(string $name): bool
    {
        // A tool that is not there is treated as one with an effect.
        return $this->tools->find($name)->changes ?? true;
    }

    #[Override]
    public function call(string $name, Call $call): ?JsonObject
    {
        $started = hrtime(true);
        $caller = $this->access->caller();
        $tool = $this->visible($name);

        if ($caller === null || $tool === null) {
            return null;
        }

        $outcome = CallOutcome::Failed;

        try {
            $result = $this->serve($tool, $caller, $call);
            $outcome = $result->outcome;

            return $result->members;
        } finally {
            $this->log->info('MCP tool call', [
                'tool' => $tool->name,
                'outcome' => $outcome->value,
                'caller' => $caller->subject,
                'milliseconds' => intdiv(hrtime(true) - $started, 1_000_000),
                'trace' => $call->trace,
            ]);
        }
    }

    /**
     * @throws Throwable what the tool throws and the client may not read
     */
    private function serve(Tool $tool, Identity $caller, Call $call): CallResult
    {
        $rate = $this->access->rate->attempt('mcp:' . $caller->subject);

        if (!$rate->allowed) {
            return CallResult::refused(CallOutcome::TooManyCalls, "There were too many calls. Try again in {$rate->retryAfter} seconds.");
        }

        try {
            return $tool->serve(arguments: $call->arguments, invocation: new Invocation($caller, $this->limits->budget(), $call), authority: $this->access->authority, key: $call->key);
        } catch (ClientSafe $refusal) {
            return CallResult::refused(CallOutcome::RefusedByTool, $refusal->clientMessage());
        }
    }

    /** The tool, when it is registered and the caller may use it now. */
    private function visible(string $name): ?Tool
    {
        $tool = $this->tools->find($name);
        $caller = $this->access->caller();

        return $tool !== null && $caller !== null && $this->access->authority->allows($caller, $tool->name) ? $tool : null;
    }
}
