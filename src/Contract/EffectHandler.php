<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Contract;

use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;

/**
 * One effect under one key. It claims the key of the operation, runs the
 * effect and stores the result in one transaction, and says what it found
 * under the key. Only a key that was never used runs anything, however much
 * time passed.
 *
 * OnceInTransaction does this around a ToolHandler, with kariricode/idempotency.
 * A use case that already keeps its key can implement the port itself.
 *
 * Preconditions: $input is of the type that the tool was registered with; the
 * authority said yes to this very call, a repeated one included.
 *
 * Thread-safety: two processes may handle the same key at once, and one of them
 * runs the effect.
 *
 * Side effects: the effect, its key and its result, or none of them. A handler
 * that cannot undo what it wrote throws TransactionLeftOpenException, and the
 * server answers and ends.
 *
 * Example:
 *
 *     public function handle(object $input, Operation $operation): Recorded
 *     {
 *         return $this->database->transactional(fn(): Recorded => $this->once($input, $operation));
 *     }
 *
 * References: KC-AI-007-R08; ADR-005; ASVS 5.0 V2.3.3, V2.3.4.
 *
 * @template I of object
 *
 * @api
 */
interface EffectHandler
{
    /**
     * @param I $input
     */
    public function handle(object $input, Operation $operation): Recorded;
}
