<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Security\Identity;
use KaririCode\Exception\Category;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Core\Codec\Call;
use KaririCode\Mcp\Core\Codec\ToolSet;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Exception\InvalidResultException;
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
 * Side effects: those of the tool, and the records of a call in the log: one
 * before its tool starts, which is all that stays of a call that is cut, and
 * one with its outcome. A call that is refused before its tool has only the
 * second, and one that cannot be recorded does not start. Of what the client
 * sent they have the trace, in the one form that it can have. The log tells a
 * hidden tool from a name that nobody registered. The client cannot.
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
    public function has(string $name, ?string $trace): bool
    {
        return $this->find($name, $trace) !== null;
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
        $found = $this->find($name, $call->meta->trace);

        if ($found === null) {
            return null;
        }

        [$caller, $tool] = $found;
        [$outcome, $replayed] = [CallOutcome::Failed, false];

        try {
            $result = $this->serve(tool: $tool, caller: $caller, call: $call);
            [$outcome, $replayed] = [$result->outcome, $result->replayed];

            return $result->members;
        } finally {
            $this->log->info('MCP tool call', [
                ...$this->who(tool: $tool, caller: $caller, trace: $call->meta->trace),
                'outcome' => $outcome->value,
                'cancelled' => $call->isCancelled(),
                'replayed' => $replayed,
                'milliseconds' => intdiv(hrtime(true) - $started, 1_000_000),
            ]);
        }
    }

    /**
     * Who calls, and the tool of this name; null when that person does not have it. A call that ends here has its record
     * from here, a decision that failed included. A name that nobody registered is the text of the client.
     *
     * @return array{Identity, Tool}|null
     */
    private function find(string $name, ?string $trace): ?array
    {
        $tool = $this->tools->find($name);
        [$caller, $outcome] = [null, CallOutcome::Failed];

        try {
            $caller = $this->access->caller();
            $outcome = match (true) {
                $tool === null => CallOutcome::UnknownTool,
                $this->visible($name, $caller) === null => CallOutcome::NotAllowed,
                default => null,
            };

            return $tool !== null && $caller !== null && $outcome === null ? [$caller, $tool] : null;
        } finally {
            if ($outcome !== null) {
                $this->log->info('MCP tool call', [...$this->who(tool: $tool, caller: $caller, trace: $trace), 'outcome' => $outcome->value]);
            }
        }
    }

    /**
     * What every record of a call begins with.
     *
     * @return array{tool: string|null, caller: string|null, tenant: string|null, trace: string|null}
     */
    private function who(?Tool $tool, ?Identity $caller, ?string $trace): array
    {
        return ['tool' => $tool?->name, 'caller' => $caller?->subject, 'tenant' => $this->tenant($caller), 'trace' => $trace];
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

        $this->log->info('MCP tool call started', $this->who(tool: $tool, caller: $caller, trace: $call->meta->trace));

        $decisions = new Decisions($this->access);

        try {
            return $tool->serve(arguments: $call->arguments, invocation: new Invocation(caller: $caller, budget: $this->limits->budget(), channel: $call), authority: $decisions, key: $call->meta->key);
        } catch (ClientSafe $failure) {
            return match ($decisions->isDeciding ? Category::Internal : Category::of($failure)) {
                // Faults of the server, whatever text they have (Specification ADR-001, decision 3). Internal is a failure of no
                // family, or of the rules: they deny, and the text is not one of the tool.
                Category::Runtime, Category::Configuration, Category::ContainerFailure, Category::Internal => throw $failure,
                default => $this->refusal($failure->clientMessage()),
            };
        }
    }

    /** The text goes to the client as a result does, so it has the same limit. */
    private function refusal(string $text): CallResult
    {
        return strlen($text) <= $this->limits->resultBytes
            ? CallResult::refused(CallOutcome::RefusedByTool, $text)
            : throw InvalidResultException::tooLarge($this->limits->resultBytes);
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
