<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\CallResult;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A tool that the application registered: a ReadingTool or a ChangingTool.
 * An application writes no third one, because what is checked before a handler
 * runs is in these two.
 *
 * A server calls serve(). An application that runs a model itself finds the
 * tool in the registry and calls it too. The rate, the records of the log and
 * the end of a tool that hangs are its own work then.
 *
 * Preconditions: $authority finds the caller of now, as Access does; the caller
 * of the invocation comes from the context of the host.
 *
 * Thread-safety: immutable; its handler is as safe as it says.
 *
 * Side effects: serve() has those of the handler.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Contract\Authority;
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\Core\ReadingTool;
 * use KaririCode\Mcp\Core\ToolRegistry;
 * use KaririCode\Mcp\Enum\CallOutcome;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\ToolInfo;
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
 *     public function __construct(public int $number) {}
 * }
 * $handler = new class implements ToolHandler {
 *     public function handle(object $input, Invocation $invocation): object { return $input; }
 * };
 * $authority = new class implements Authority {   // Access in an application
 *     public function allows(Identity $caller, string $tool, ?object $input = null): bool
 *     {
 *         return $input === null || $input->number === 42;
 *     }
 * };
 * $type = TypedObject::of(InvoiceNumber::class);
 * $tools = new ToolRegistry(new ReadingTool(new ToolInfo('find_invoice', 'Finds an invoice.'), $type, $type, $handler));
 *
 * $tool = $tools->find('find_invoice');   // the name and the arguments that a model proposed
 * $serve = static fn (array $arguments) => $tool->serve(new JsonObject($arguments),
 *     new Invocation($ana, Budget::of(milliseconds: 1_000, resultBytes: 4_096)), $authority, key: null);
 *
 * assert($serve(['number' => 42])->result->json === '{"number":42}');
 * assert($serve(['number' => 43])->outcome === CallOutcome::NotAllowed);
 * assert($serve(['number' => '42'])->outcome === CallOutcome::InvalidArguments);
 * ```
 *
 * References: KC-AI-007-R02 to R04, R08; ADR-003, ADR-007.
 *
 * @experimental
 */
interface Tool
{
    public string $name { get; }

    /** Whether a call can change something, and so needs a key. */
    public bool $changes { get; }

    /** What tools/list says of the tool. */
    public JsonObject $definition { get; }

    /**
     * Reads the arguments, asks the authority about them, and only then runs
     * the handler. A refusal is a result. What the handler throws comes out as
     * it is, and so does a result of it that does not fit its type.
     *
     * @param string|null $key the idempotency key of the call. A tool that changes something answers invalid_arguments
     *                         unless it is a text of 16 to 255 letters, digits, "-", ".", "_" or "~"; one that reads ignores it
     */
    public function serve(JsonObject $arguments, Invocation $invocation, Authority $authority, ?string $key): CallResult;
}
