<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Override;
use PDO;

/**
 * A connection that does not roll back. The database undoes the transaction
 * only when the connection ends.
 */
final class StuckTransaction extends PDO
{
    #[Override]
    public function rollBack(): bool
    {
        return false;
    }
}
