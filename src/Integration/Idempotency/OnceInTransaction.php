<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Integration\Idempotency;

use Closure;
use KaririCode\Contract\Security\Identity;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Mcp\Contract\EffectHandler;
use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\Exception\KeyNotKeptException;
use KaririCode\Mcp\Exception\OperationRefusedException;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;
use KaririCode\Serializer\Core\CanonicalJson;
use Override;

/**
 * Runs a ToolHandler once for each key, with the rules of
 * kariricode/idempotency. The key, what the handler writes and its result are
 * one transaction: a server that dies before the commit leaves nothing, and
 * one that dies after it leaves the result for the call that is repeated.
 *
 * A key belongs to one caller of one tenant. The tenant is a claim of the
 * identity, and an identity without it cannot use the tool.
 *
 * The claim waits while another transaction holds the key. When it returned,
 * the operation is asked once more whether it may go on: a call that is late,
 * cancelled or no longer allowed by then starts nothing, reads no stored
 * result, and leaves no new key.
 *
 * Preconditions: $transaction opens a transaction on the connection that the
 * store of $idempotency and the handler use, commits what the work wrote when
 * it returns, and undoes it when it throws. When the database ends it before,
 * as on a deadlock, nothing that the work wrote stays without its key: that is
 * PdoStore::transactional() of kariricode/idempotency 1.1.1. The handler has no
 * effect outside that database. Rights and identities that are read through
 * that connection are those of now, except on PostgreSQL under REPEATABLE READ
 * or SERIALIZABLE, where they have to come from another one.
 *
 * Thread-safety: as safe as the store; two processes with one key run the
 * effect once.
 *
 * Side effects: the transaction, with the effect of the handler. The check that
 * McpServer has from the host says whether one stayed open.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Security\Identity;
 * use KaririCode\Idempotency\Core\Idempotency;
 * use KaririCode\Idempotency\Core\Store\PdoStore;
 * use KaririCode\Mcp\Contract\ToolHandler;
 * use KaririCode\Mcp\Integration\Idempotency\OnceInTransaction;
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
 * final class OpenInvoice implements ToolHandler
 * {
 *     public int $runs = 0;
 *     public function handle(object $input, Invocation $invocation): object
 *     {
 *         ++$this->runs;
 *         return new Receipt($input->total);
 *     }
 * }
 * $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
 * $pdo->exec(PdoStore::createTable('sqlite'));
 * $store = new PdoStore($pdo);
 * $open = new OpenInvoice();
 * $once = new OnceInTransaction($open, new Idempotency($store), $store->transactional(...));
 *
 * $operation = new Operation(
 *     tool: 'open_invoice',
 *     key: 'order-2026-000042',
 *     digest: hash('sha256', 'total=2500'),
 *     invocation: new Invocation($ana, Budget::of(1_000, 4_096)),
 *     output: TypedObject::of(Receipt::class),
 *     allowed: static fn(): bool => true,   // in a server: the authority, for the caller of now
 * );
 * $once->handle(new Receipt(2_500), $operation);
 * $repeated = $once->handle(new Receipt(2_500), $operation);
 *
 * assert($open->runs === 1 && $repeated->result?->json === '{"total":2500}');
 * ```
 *
 * References: KC-AI-007-R04, R08, R09; ADR-005, ADR-008; ASVS 5.0
 * V2.3.3, V2.3.4, V8.3.1.
 *
 * @template I of object
 * @template O of object
 *
 * @implements EffectHandler<I>
 *
 * @experimental
 */
final readonly class OnceInTransaction implements EffectHandler
{
    /**
     * @param ToolHandler<I, O>                      $handler
     * @param Closure(Closure(): Recorded): Recorded $transaction
     *
     * @throws KeyNotKeptException for a store that commits by itself
     */
    public function __construct(
        private ToolHandler $handler,
        private Idempotency $idempotency,
        private Closure $transaction,
        private string $tenantClaim = Access::TENANT_CLAIM,
    ) {
        if (!$idempotency->isTransactional()) {
            throw KeyNotKeptException::storeOutsideTheTransaction();
        }
    }

    #[Override]
    public function handle(object $input, Operation $operation): Recorded
    {
        if ($operation->invocation->budget->isOver()) {
            return Recorded::late();
        }

        $scope = $this->scope($operation->invocation->caller);

        try {
            return ($this->transaction)(fn(): Recorded => $this->once(input: $input, operation: $operation, scope: $scope));
        } catch (OperationRefusedException $refused) {
            return $refused->refusal;
        }
    }

    /**
     * @param I $input
     */
    private function once(object $input, Operation $operation, string $scope): Recorded
    {
        if ($operation->invocation->budget->isOver()) {
            return Recorded::late();
        }

        // Nothing may be read in the transaction before this. MySQL and MariaDB go on showing what was committed at its first read.
        $claim = $this->idempotency->begin(key: new IdempotencyKey($operation->key), fingerprint: $operation->digest, scope: $scope);

        $refusal = $operation->refusal();

        // The claim may have waited for another transaction. What it took is
        // undone, so no key stays for an effect that never started.
        if ($refusal !== null) {
            throw OperationRefusedException::afterTheClaim($refusal);
        }

        return match ($claim->outcome) {
            Outcome::Acquired => $this->run(input: $input, operation: $operation, claim: $claim),
            Outcome::Replayed => self::replayed($operation, (string) $claim->payload),
            Outcome::Mismatched => Recorded::conflict(),
            Outcome::Expired => Recorded::alreadyRan(),
            Outcome::Outstanding, Outcome::Interrupted => Recorded::unknown(),
        };
    }

    /**
     * @param I $input
     */
    private function run(object $input, Operation $operation, Claim $claim): Recorded
    {
        $result = $operation->check($this->handler->handle($input, $operation->invocation));

        return $this->idempotency->complete($claim, $result->json) ? Recorded::answered($result) : throw KeyNotKeptException::claimLost();
    }

    private static function replayed(Operation $operation, string $json): Recorded
    {
        $result = $operation->stored($json);

        return $result === null ? Recorded::alreadyRan() : Recorded::replayed($result);
    }

    private function scope(Identity $caller): string
    {
        $tenant = Access::tenantOf($caller, $this->tenantClaim) ?? throw KeyNotKeptException::callerWithoutTenant($this->tenantClaim);

        return CanonicalJson::of([$tenant, $caller->subject]);
    }
}
