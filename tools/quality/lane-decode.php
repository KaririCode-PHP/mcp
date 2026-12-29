<?php

declare(strict_types=1);

/*
 * The lanes decode-1k, decode-16k and decode-64k of kcode perf:cachegrind
 * (Specification 4.11.1 §13.4): what it costs to read a message of the client,
 * from the text of its line to a request whose names and numbers are safe.
 *
 * usage: lane-decode.php <passes> <KiB of a message>
 *
 * A pass reads 64 KiB in messages of that size, so the three counts differ by
 * what a message costs beside its bytes. Every message is looked at (E-094),
 * and a run that did not read all of them fails.
 */

use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Request;
use KaririCode\Serializer\ValueObject\JsonObject;

use function KaririCode\Mcp\Quality\request;

use const KaririCode\Mcp\Quality\INVOICE_LINE;
use const KaririCode\Mcp\Quality\LANE_KIB;
use const KaririCode\Mcp\Quality\LANE_WARMUP;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/request.php';

// The cycle collector runs when its buffer is full, which has nothing to do with this work (§13.4).
gc_disable();

[$passes, $kib] = [(int) ($argv[1] ?? 1), (int) ($argv[2] ?? 1)];
$line = rtrim(request($kib), "\n");
$messages = $passes * intdiv(LANE_KIB, $kib);
$reader = new MessageReader();

foreach (LANE_WARMUP as $size => $times) {
    $before = rtrim(request($size), "\n");

    for ($i = 0; $i < $times; ++$i) {
        $reader->read($before);
    }
}

$lines = 0;

for ($i = 0; $i < $messages; ++$i) {
    $message = $reader->read($line);
    $arguments = $message instanceof Request ? $message->params->members['arguments'] ?? null : null;
    $read = $arguments instanceof JsonObject ? $arguments->members['lines'] ?? null : null;
    $lines += is_array($read) ? count($read) : 0;
}

if ($lines !== $messages * substr_count($line, INVOICE_LINE)) {
    fwrite(STDERR, "The lane read {$lines} lines of {$messages} messages.\n");
    exit(1);
}
