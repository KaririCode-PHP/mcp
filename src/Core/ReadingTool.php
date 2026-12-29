<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Mcp\Contract\Authority;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\CheckedResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;

/**
 * A tool that has no effect, so it may run as often as it is called. Whoever
 * registers it says so; a tool that writes anything is a ChangingTool.
 *
 * Preconditions: the handler changes nothing.
 *
 * Thread-safety: immutable; the handler is as safe as it says.
 *
 * Side effects: none, as the application declares.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Authority;
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\Core\ReadingTool;
 * use KaririCode\Mcp\Enum\CallOutcome;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 * use KaririCode\OpenApi\Attribute\Property;
 * use KaririCode\Serializer\ValueObject\JsonObject;
 *
 * $ana = new class implements Identity {
 *     public string $subject = 'ana';
 *     public array $roles = [], $scopes = [], $claims = ['tenant_id' => 'acme'];
 *     public function hasRole(string $role): bool { return false; }
 *     public function hasScope(string $scope): bool { return false; }
 *     public function hasAnyRole(string ...$roles): bool { return false; }
 *     public function hasAllScopes(string ...$scopes): bool { return false; }
 *     public function claim(string $key, mixed $default = null): mixed
 *     {
 *         return $this->claims[$key] ?? $default;
 *     }
 *     public function isAnonymous(): bool { return false; }
 * };
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(#[Property(minimum: 1)] public int $number) {}
 * }
 * $find = new class implements ToolHandler {
 *     public function handle(object $input, Invocation $invocation): object { return $input; }
 * };
 * $tool = new ReadingTool(
 *     new ToolInfo('find_invoice', 'Finds one invoice by its number.'),
 *     TypedObject::of(InvoiceNumber::class), TypedObject::of(InvoiceNumber::class), $find);
 * $authority = new class implements Authority {
 *     public function allows(Identity $caller, string $tool, ?object $input = null): bool
 *     {
 *         return true;
 *     }
 * };
 *
 * $result = $tool->serve(new JsonObject(['number' => 42]),
 *     new Invocation($ana, Budget::of(1_000, 4_096)), $authority, key: null);
 * assert($result->outcome === CallOutcome::Answered);
 * ```
 *
 * References: KC-AI-007-R02 to R04; ADR-003, ADR-004.
 *
 * @template I of object
 * @template O of object
 *
 * @experimental
 */
final readonly class ReadingTool implements Tool
{
    public string $name;

    public bool $changes;

    public JsonObject $definition;

    /**
     * @param ToolType<I>       $input
     * @param ToolType<O>       $output
     * @param ToolHandler<I, O> $handler
     */
    public function __construct(
        ToolInfo $info,
        private ToolType $input,
        private ToolType $output,
        private ToolHandler $handler,
    ) {
        $this->changes = false;
        $this->name = $info->name;
        $this->definition = ToolDefinition::of(info: $info, input: $input, output: $output, changes: false);
    }

    /**
     * @throws InvalidResultException when the handler returns what its type does not allow
     */
    #[Override]
    public function serve(JsonObject $arguments, Invocation $invocation, Authority $authority, ?string $key): CallResult
    {
        try {
            $input = $this->input->read($arguments);
        } catch (RefusedValueException $refused) {
            return CallResult::refused(CallOutcome::InvalidArguments, $refused->clientMessage());
        }

        return match (true) {
            !$authority->allows(caller: $invocation->caller, tool: $this->name, input: $input) => CallResult::refused(CallOutcome::NotAllowed),
            $invocation->budget->isOver() => CallResult::refused(CallOutcome::Late),
            default => CallResult::answered(CheckedResult::of(
                output: $this->handler->handle($input, $invocation),
                type: $this->output,
                bytes: $invocation->budget->resultBytes,
            )),
        };
    }
}
