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
 *     new ReadingTool(
 *         new ToolInfo('find_invoice', 'Finds one invoice by its number.'),
 *         input: TypedObject::of(InvoiceNumber::class),
 *         output: TypedObject::of(Invoice::class),
 *         handler: new FindInvoice($invoices),
 *     );
 *
 * References: KC-AI-007-R02 to R04; ADR-003, ADR-004.
 *
 * @template I of object
 * @template O of object
 *
 * @api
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
