<?php

declare(strict_types=1);

// A server in a process of its own, over the database of DESK_DATABASE.
//
// With DESK_DIES=before-commit or after-commit it kills itself at that point,
// and with hang-after-commit it does nothing more from there.
//
// DESK_PLACE is a directory in which the test and the server see each other.
// The caller is a clerk while there is no file "no-role". It has the right
// while there is no file "no-right" and one row in the table "rights", which
// the server reads through the connection of its transaction. Each decision
// over a call is a line in "decisions". With DESK_HOLDS the tool writes "held"
// when its effect is done, and ends its transaction when there is a file
// "commit" or "refuse", or after 20 seconds.

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Invoice;
use KaririCode\Mcp\Tests\Support\InvoiceMissing;

require __DIR__ . '/../../src/Core/Wire.php';

$wire = Wire::claim();

require __DIR__ . '/../../vendor/autoload.php';

$user = getenv('DESK_USER');
$desk = new Desk(database: (string) getenv('DESK_DATABASE'), user: $user === false ? null : $user);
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

$place = getenv('DESK_PLACE');

if ($place !== false) {
    $desk->identity = static fn(): Caller => is_file("{$place}/no-role") ? Caller::of() : Caller::of('ana', 'acme', 'clerk');
    $desk->rights->rule = static function (Identity $caller, ?object $input) use ($desk, $place): bool {
        $allowed = $caller->hasRole('clerk') && !is_file("{$place}/no-right") && $desk->rows('rights') === 1;

        if ($input !== null) {
            file_put_contents("{$place}/decisions", $allowed ? "yes\n" : "no\n", FILE_APPEND);
        }

        return $allowed;
    };
}

if (getenv('DESK_HOLDS') !== false) {
    $desk->openInvoice->after = static function (Invoice $invoice) use ($place): Invoice {
        touch("{$place}/held");
        $end = microtime(true) + 20.0;

        while (!is_file("{$place}/commit")) {
            if (is_file("{$place}/refuse") || microtime(true) > $end) {
                throw new InvoiceMissing();
            }

            usleep(5_000);
        }

        return $invoice;
    };
}

$desk->server()->serve($wire);
