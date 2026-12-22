<?php

declare(strict_types=1);

// A server in a process of its own, over the database of DESK_DATABASE. With
// DESK_DIES=before-commit or after-commit it kills itself at that point, and with
// hang-after-commit it does nothing more from there.

use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Invoice;

require __DIR__ . '/../../src/Core/Wire.php';

$wire = Wire::claim();

require __DIR__ . '/../../vendor/autoload.php';

$desk = new Desk(database: (string) getenv('DESK_DATABASE'));
$die = static function (): void {
    posix_kill(posix_getpid(), SIGKILL);
};

match (getenv('DESK_DIES')) {
    'before-commit' => $desk->openInvoice->after = static function (Invoice $invoice) use ($die): Invoice {
        $die();

        return $invoice;
    },
    'after-commit' => $desk->afterCommit = $die,
    'hang-after-commit' => $desk->afterCommit = static function (): void {
        sleep(1_000);
    },
    default => null,
};

$desk->server()->serve($wire);
