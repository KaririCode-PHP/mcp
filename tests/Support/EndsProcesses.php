<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use PHPUnit\Framework\Attributes\Before;

/**
 * For a test that makes a supervisor, starts its command or calls kill(). A mutant of ProcessTree can take every process of its
 * user for a part of the server and end it, so none of these tests runs under Infection. UnderInfectionTest finds one that forgets this.
 */
trait EndsProcesses
{
    #[Before]
    protected function runsNoMutant(): void
    {
        if (getenv('INFECTION') !== false) {
            self::markTestSkipped('A mutant of ProcessTree can end every process of its user.');
        }
    }
}
