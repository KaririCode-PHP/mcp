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
use KaririCode\Mcp\Exception\TransactionLeftOpenException;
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
 * Preconditions: $transaction opens a transaction on the connection that the
 * store of $idempotency and the handler use, commits what the work wrote when
 * it returns, and undoes it when it throws; $isOpen asks that same connection;
 * the handler has no effect outside that database.
 *
 * Thread-safety: as safe as the store; two processes with one key run the
 * effect once.
 *
 * Side effects: the transaction, with the effect of the handler. When it could
 * not be ended, TransactionLeftOpenException ends the server.
 *
 * Example:
 *
 *     new OnceInTransaction(new OpenInvoice($pdo), $idempotency, $store->transactional(...), $pdo->inTransaction(...));
 *
 * References: KC-AI-007-R08; ADR-005; ASVS 5.0 V2.3.3, V2.3.4.
 *
 * @template I of object
 * @template O of object
 *
 * @implements EffectHandler<I>
 *
 * @api
 */
final readonly class OnceInTransaction implements EffectHandler
{
    /**
     * @param ToolHandler<I, O>                      $handler
     * @param Closure(Closure(): Recorded): Recorded $transaction
     * @param Closure(): bool                        $isOpen      whether the connection of that transaction still has one
     *
     * @throws KeyNotKeptException for a store that commits by itself
     */
    public function __construct(
        private ToolHandler $handler,
        private Idempotency $idempotency,
        private Closure $transaction,
        private Closure $isOpen,
        private string $tenantClaim = 'tenant_id',
    ) {
        if (!$idempotency->isTransactional()) {
            throw KeyNotKeptException::storeOutsideTheTransaction();
        }
    }

    #[Override]
    public function handle(object $input, Operation $operation): Recorded
    {
        $scope = $this->scope($operation->invocation->caller);

        try {
            return ($this->transaction)(fn(): Recorded => $this->once(input: $input, operation: $operation, scope: $scope));
        } finally {
            // PHP keeps the failure in flight as the last cause of this one.
            if (($this->isOpen)()) {
                throw TransactionLeftOpenException::afterAnEffect();
            }
        }
    }

    /**
     * @param I $input
     */
    private function once(object $input, Operation $operation, string $scope): Recorded
    {
        $claim = $this->idempotency->begin(key: new IdempotencyKey($operation->key), fingerprint: $operation->digest, scope: $scope);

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

        return $this->idempotency->complete($claim, $result->json) ? Recorded::stored($result) : throw KeyNotKeptException::claimLost();
    }

    private static function replayed(Operation $operation, string $json): Recorded
    {
        $result = $operation->stored($json);

        return $result === null ? Recorded::alreadyRan() : Recorded::stored($result);
    }

    private function scope(Identity $caller): string
    {
        /** @var mixed $tenant Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $tenant = $caller->claim($this->tenantClaim);

        return is_string($tenant) && $tenant !== ''
            ? CanonicalJson::of([$tenant, $caller->subject])
            : throw KeyNotKeptException::callerWithoutTenant($this->tenantClaim);
    }
}
