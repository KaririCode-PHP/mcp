<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Quality;

use KaririCode\Mcp\Tests\Support\Desk;

/** The KiB of messages that one pass of a lane reads, whatever the size of a message is. */
const LANE_KIB = 64;

/**
 * How many messages of so many KiB come before the first pass, so that the JIT has compiled what each message runs. A longer
 * message runs loops that a short one leaves early. When their code is compiled in the pass that is counted, the lane can be
 * more than 1% above its baseline although the code does no more work, and which change moves it there is a matter of chance.
 */
const LANE_WARMUP = [1 => 256, 4 => 24];

/** What every line of the invoice is. The lanes count it to know that they read all of it. */
const INVOICE_LINE = '{"text":"Dom Casmurro, hardcover","quantity":2}';

/**
 * One tools/call of exactly this many KiB, its line break included: an
 * invoice with as many lines as fit. The name of the customer fills the rest.
 */
function request(int $kib): string
{
    $message = static fn(string $customer, string $lines): string => Desk::line('read_invoice', '{"customer":"' . $customer . '","total":3450,"lines":[' . $lines . ']}') . "\n";
    $room = $kib * 1_024 - strlen($message('', ''));
    $lines = intdiv($room, strlen(INVOICE_LINE) + 1);

    return $message(str_repeat('n', $room - $lines * (strlen(INVOICE_LINE) + 1) + 1), implode(',', array_fill(0, $lines, INVOICE_LINE)));
}
