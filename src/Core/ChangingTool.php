<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core;

use KaririCode\Mcp\Contract\Authority;
use KaririCode\Mcp\Contract\EffectHandler;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\Serializer\ValueObject\JsonObject;
use Override;

/**
 * A tool with an effect. A call to it has a key, and runs the effect once for
 * that key, however often it is repeated and however much time passed.
 *
 * The authority is asked about the input on every call, before the handler
 * looks under the key: a caller that lost the right does not read the stored
 * result either.
 *
 * Preconditions: the handler keeps the key, the effect and the result in one
 * transaction (OnceInTransaction does).
 *
 * Thread-safety: immutable; the handler is as safe as it says.
 *
 * Side effects: the effect of the handler, once for each key.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Contract\EffectHandler;
 * use KaririCode\Mcp\Core\ChangingTool;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Operation;
 * use KaririCode\Mcp\ValueObject\Recorded;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
 * use KaririCode\OpenApi\Attribute\Property;
 * use KaririCode\Serializer\Core\CanonicalJson;
 *
 * final readonly class InvoiceNumber
 * {
 *     public function __construct(#[Property(minimum: 1)] public int $number) {}
 * }
 * $handler = new class implements EffectHandler {
 *     public function handle(object $input, Operation $operation): Recorded
 *     {
 *         return Recorded::stored($operation->check($input));
 *     }
 * };
 * $tool = new ChangingTool(
 *     new ToolInfo('open_invoice', 'Opens an invoice with the next number.'),
 *     input: TypedObject::of(InvoiceNumber::class),
 *     output: TypedObject::of(InvoiceNumber::class),
 *     handler: $handler,   // OnceInTransaction in an application
 * );
 *
 * assert($tool->changes);   // so a call needs a key
 * assert(str_contains(CanonicalJson::of($tool->definition), '"readOnlyHint":false'));
 * ```
 *
 * References: KC-AI-007-R02 to R04, R08; ADR-003, ADR-005.
 *
 * @template I of object
 * @template O of object
 *
 * @api
 */
final readonly class ChangingTool implements Tool
{
    public string $name;

    public bool $changes;

    public JsonObject $definition;

    /**
     * @param ToolType<I>      $input
     * @param ToolType<O>      $output
     * @param EffectHandler<I> $handler
     */
    public function __construct(
        ToolInfo $info,
        private ToolType $input,
        private ToolType $output,
        private EffectHandler $handler,
    ) {
        $this->changes = true;
        $this->name = $info->name;
        $this->definition = ToolDefinition::of(info: $info, input: $input, output: $output, changes: true);
    }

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
            default => $this->dispatch($input, $this->operation(arguments: $arguments, invocation: $invocation, key: (string) $key)),
        };
    }

    /** @param I $input */
    private function dispatch(object $input, Operation $operation): CallResult
    {
        // Canonical digest construction can consume the remaining invocation time.
        return $operation->invocation->budget->isOver()
            ? CallResult::refused(CallOutcome::Late)
            : CallResult::recorded($this->handler->handle($input, $operation));
    }

    private function operation(JsonObject $arguments, Invocation $invocation, string $key): Operation
    {
        return new Operation(tool: $this->name, key: $key, digest: RequestDigest::of($this->name, $arguments), invocation: $invocation, output: $this->output);
    }
}
