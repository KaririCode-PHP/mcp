<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\ToolSet;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The registered tools as one caller sees them. A tool that the caller may not
 * use does not exist for it: the list leaves it out, and a call to it reads
 * like a call to a name that was never registered. The list is a help for the
 * client and not a control, so each call is decided again, for the caller that
 * the host finds then.
 *
 * Preconditions: those of Access.
 *
 * Thread-safety: one call runs at a time.
 *
 * Side effects: those of the tool; one line in the log for each call, refused
 * ones included, with labels of a closed set and nothing that the client sent.
 * The log tells a hidden tool from a name that nobody registered. The client
 * cannot.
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
        private LoggerInterface $log,
        private Limits $limits,
    ) {}

    #[Override]
    public function definitions(): array
    {
        $caller = $this->access->caller();
        $visible = array_filter($this->tools->all(), fn(Tool $tool): bool => $this->visible($tool->name, $caller) !== null);

        return array_values(array_map(static fn(Tool $tool): JsonObject => $tool->definition, $visible));
    }

    #[Override]
    public function has(string $name): bool
    {
        $caller = $this->access->caller();
        $there = $this->visible($name, $caller) !== null;

        if (!$there) {
            $this->missing($name, $caller);
        }

        return $there;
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
        $tool = $this->visible($name, $caller);

        if ($caller === null || $tool === null) {
            $this->missing($name, $caller);

            return null;
        }

        $outcome = CallOutcome::Failed;

        try {
            $result = $this->serve(tool: $tool, caller: $caller, call: $call);
            $outcome = $result->outcome;

            return $result->members;
        } finally {
            $this->record(tool: $tool->name, outcome: $outcome, caller: $caller, more: ['milliseconds' => intdiv(hrtime(true) - $started, 1_000_000), 'trace' => $call->trace]);
        }
    }

    /** A call to a tool that the caller does not have, for the log. A name that nobody registered is the text of the client. */
    private function missing(string $name, ?Identity $caller): void
    {
        $tool = $this->tools->find($name);

        $this->record(tool: $tool?->name, outcome: $tool === null ? CallOutcome::UnknownTool : CallOutcome::NotAllowed, caller: $caller);
    }

    /**
     * @param array<string, int|string|null> $more
     */
    private function record(?string $tool, CallOutcome $outcome, ?Identity $caller, array $more = []): void
    {
        $this->log->info('MCP tool call', ['tool' => $tool, 'outcome' => $outcome->value, 'caller' => $caller?->subject, 'tenant' => $this->tenant($caller), ...$more]);
    }

    /**
     * @throws Throwable what the tool throws and the client may not read
     */
    private function serve(Tool $tool, Identity $caller, Call $call): CallResult
    {
        $rate = $this->access->rate->attempt('mcp:' . CanonicalJson::of([$this->tenant($caller), $caller->subject]));

        if (!$rate->allowed) {
            return CallResult::refused(CallOutcome::TooManyCalls, "There were too many calls. Try again in {$rate->retryAfter} seconds.");
        }

        try {
            return $tool->serve(arguments: $call->arguments, invocation: new Invocation(caller: $caller, budget: $this->limits->budget(), channel: $call), authority: $this->access, key: $call->key);
        } catch (ClientSafe $refusal) {
            return CallResult::refused(CallOutcome::RefusedByTool, $refusal->clientMessage());
        }
    }

    private function tenant(?Identity $caller): ?string
    {
        return $caller === null ? null : Access::tenantOf($caller, $this->access->tenantClaim);
    }

    /** The tool, when it is registered and the caller may use it now. */
    private function visible(string $name, ?Identity $caller): ?Tool
    {
        $tool = $this->tools->find($name);

        return $tool !== null && $caller !== null && $this->access->authority->allows($caller, $tool->name) ? $tool : null;
    }
}
