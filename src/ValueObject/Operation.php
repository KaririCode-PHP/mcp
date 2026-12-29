<?php

declare(strict_types=1);

namespace KaririCode\Mcp\ValueObject;

use Closure;
use KaririCode\Mcp\Contract\ToolType;
use KaririCode\Mcp\Exception\InvalidResultException;
use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The effect that a call intends: the key that the client chose for it, and the
 * digest of what it asks. The same key with another digest is another request.
 *
 * Preconditions: the key has the form that ADR-003 gives it.
 *
 * Thread-safety: belongs to one call.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Mcp\Enum\CallOutcome;
 * use KaririCode\Mcp\Integration\OpenApi\TypedObject;
 * use KaririCode\Mcp\ValueObject\Budget;
 * use KaririCode\Mcp\ValueObject\Invocation;
 * use KaririCode\Mcp\ValueObject\Operation;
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
 * final readonly class Receipt
 * {
 *     public function __construct(public int $total) {}
 * }
 * assert(Operation::key('short') === null);   // a key has 16 to 255 characters
 *
 * $allowed = true;
 * $operation = new Operation(
 *     tool: 'open_invoice',
 *     key: 'order-2026-000042',
 *     digest: hash('sha256', 'total=2500'),
 *     invocation: new Invocation($ana, Budget::of(1_000, 4_096)),
 *     output: TypedObject::of(Receipt::class),
 *     allowed: static function () use (&$allowed): bool { return $allowed; },
 * );
 *
 * assert($operation->refusal() === null);   // the effect may start
 * $allowed = false;                         // the right was taken away
 * assert($operation->refusal()?->outcome === CallOutcome::NotAllowed);
 *
 * assert($operation->check(new Receipt(2_500))->json === '{"total":2500}');
 * assert($operation->stored('{"total":"2500"}') === null);   // no longer fits the type
 * ```
 *
 * References: KC-AI-007-R04, R08, R09; ADR-003, ADR-005, ADR-008; RFC 8785.
 *
 * @experimental
 */
final readonly class Operation
{
    /** The MCP extension that carries the key (ADR-003). */
    public const string EXTENSION = 'org.kariricode/idempotency';

    /** Where the key is in params._meta. */
    public const string KEY_NAME = 'org.kariricode/idempotencyKey';

    /** The unreserved characters of RFC 3986, 16 to 255 of them: a UUID has this form. */
    private const string KEY_FORM = '/\A[A-Za-z0-9\-._~]{16,255}\z/';

    /**
     * @param string           $digest  SHA-256 of the tool and its arguments in canonical JSON
     * @param ToolType<object> $output
     * @param Closure(): bool  $allowed whether the caller may make the call, asked anew each time
     */
    public function __construct(
        public string $tool,
        public string $key,
        public string $digest,
        public Invocation $invocation,
        private ToolType $output,
        private Closure $allowed,
    ) {}

    /** The value as a key, or null when it has not the form of one. */
    public static function key(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::KEY_FORM, $value) === 1 ? $value : null;
    }

    /**
     * Why the effect may not start and no stored result may be read, or null
     * when nothing is against it. The answer is about now: ask it again after
     * anything that can wait, as the claim of a key does.
     *
     * @phpstan-impure
     */
    public function refusal(): ?Recorded
    {
        return match (true) {
            $this->invocation->budget->isOver() => Recorded::late(),
            $this->invocation->isCancelled() => Recorded::cancelled(),
            !($this->allowed)() => Recorded::notAllowed(),
            // The decision took time of the call too.
            $this->invocation->budget->isOver() => Recorded::late(),
            default => null,
        };
    }

    /**
     * Checks what the effect returned. Call it before the transaction commits:
     * a result that nobody could read again undoes the effect.
     *
     * @throws InvalidResultException
     */
    public function check(object $output): CheckedResult
    {
        return CheckedResult::of(output: $output, type: $this->output, bytes: $this->invocation->budget->resultBytes);
    }

    /**
     * The result that was stored by check(), or null when it does not fit the
     * tool any more: the operation ran, and a later version of the tool cannot
     * say what it returned.
     */
    public function stored(string $json): ?CheckedResult
    {
        try {
            $value = StrictJsonReader::read(json: $json, format: 'stored result');

            return $value instanceof JsonObject ? $this->check($this->output->read($value)) : null;
        } catch (MalformedPayloadException|RefusedValueException|InvalidResultException) {
            return null;
        }
    }
}
