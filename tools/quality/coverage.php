<?php

declare(strict_types=1);

/*
 * The floors of Specification 4.11.1 §19.5: the tests run at least 90% of the
 * statements of the domain, and at least 80% of all statements in src/.
 *
 * usage: coverage.php <Clover report of PHPUnit>
 *
 * The report has to name every file of src/, so that none is left out of the
 * sum. Exit 0 when both floors hold.
 */

use KaririCode\Mcp\Tests\Support\SourceTree;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** The folders with the rules of the library. The others hold its adapters and its failures. */
const DOMAIN = ['Contract', 'Core', 'Enum', 'ValueObject'];

$measured = [];

foreach (Dom\XMLDocument::createFromFile($argv[1] ?? '')->querySelectorAll('file') as $file) {
    // The sum of a file is behind those of its classes.
    $sum = $file->lastElementChild;
    $measured[(string) $file->getAttribute('name')] = [(int) $sum?->getAttribute('coveredstatements'), (int) $sum?->getAttribute('statements')];
}

$covered = $statements = ['domain' => 0, 'all' => 0];

foreach (array_keys(SourceTree::files('src')) as $file) {
    [$ran, $all] = $measured[dirname(__DIR__, 2) . "/src/{$file}"] ?? throw new RuntimeException("The report does not name src/{$file}.");

    foreach (in_array(strstr($file, '/', true), DOMAIN, true) ? ['domain', 'all'] : ['all'] as $part) {
        $covered[$part] += $ran;
        $statements[$part] += $all;
    }
}

$below = 0;

foreach (['domain' => 90, 'all' => 80] as $part => $floor) {
    $percent = $statements[$part] === 0 ? 0.0 : 100 * $covered[$part] / $statements[$part];
    printf("%-6s %5d of %5d statements ran: %.2f%%, at least %d%%\n", $part, $covered[$part], $statements[$part], $percent, $floor);
    $below += $percent < $floor ? 1 : 0;
}

exit($below === 0 ? 0 : 1);
