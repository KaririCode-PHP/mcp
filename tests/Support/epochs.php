<?php

declare(strict_types=1);

use KaririCode\Mcp\Core\Codec\Pulse;

require __DIR__ . '/../../vendor/autoload.php';

$mode = $argv[1];
$epochs = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
if (!is_array($epochs) || !array_is_list($epochs)) {
    exit(1);
}

$pulse = Pulse::toSupervisor();
$pulse->idle();

if ($mode === 'quiet-idle') {
    usleep(450_000);
}

foreach ($epochs as $index => $epoch) {
    if (!is_array($epoch) || !isset($epoch[0], $epoch[1]) || !is_int($epoch[0]) || !is_int($epoch[1]) || $epoch[0] < 0 || $epoch[1] < 0) {
        exit(1);
    }
    [$out, $err] = $epoch;
    $pulse->busy();
    if ($index === 1) {
        file_put_contents($argv[3], 'second-dispatch');
    }
    fwrite(STDOUT, str_repeat('o', $out));
    fwrite(STDERR, str_repeat('e', $err));
    if ($mode === 'active-eof') {
        exit(0);
    }
    $pulse->idle();
}

if ($mode === 'final-tail') {
    fwrite(STDERR, str_repeat('t', 129));
}
