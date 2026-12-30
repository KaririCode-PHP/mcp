<?php

declare(strict_types=1);

/*
 * The lanes call-1k, call-16k and call-64k of kcode perf:cachegrind
 * (Specification 4.12.0 §13.4): what a tools/call costs from the bytes of the
 * request to the bytes of the answer, with a tool that returns the invoice it
 * was given. The answer has it twice, as the protocol wants it: as data and as
 * text.
 *
 * usage: lane-call.php <passes> <KiB of a request>
 *
 * A pass makes as many calls as 64 KiB of requests hold, each one after the
 * answer of the last one. Every answer is read (E-094), and a run in which one
 * is not the whole invoice fails.
 */

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\Authority;
use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\Core\McpServer;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\ToolRegistry;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\NewInvoice;
use KaririCode\Mcp\Tests\Support\Rate;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\Invocation;
use KaririCode\Mcp\ValueObject\ServerInfo;
use KaririCode\Mcp\ValueObject\ToolInfo;
use Psr\Log\NullLogger;

use function KaririCode\Mcp\Quality\request;

use const KaririCode\Mcp\Quality\INVOICE_LINE;
use const KaririCode\Mcp\Quality\LANE_KIB;
use const KaririCode\Mcp\Quality\LANE_WARMUP;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/request.php';

// The cycle collector runs when its buffer is full, which has nothing to do with this work (§13.4).
gc_disable();

/** @implements ToolHandler<NewInvoice, NewInvoice> */
final readonly class ReadInvoice implements ToolHandler
{
    #[Override]
    public function handle(object $input, Invocation $invocation): NewInvoice
    {
        return $input;
    }
}

final readonly class Everything implements Authority
{
    #[Override]
    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        return true;
    }
}

[$passes, $kib] = [(int) ($argv[1] ?? 1), (int) ($argv[2] ?? 1)];
$request = request($kib);
$ana = Caller::of('ana', 'acme');
$server = new McpServer(
    info: new ServerInfo('lane', '1.0.0'),
    tools: new ToolRegistry(new ReadingTool(
        new ToolInfo('read_invoice', 'Returns the invoice that it was given.'),
        input: TypedObject::of(NewInvoice::class),
        output: TypedObject::of(NewInvoice::class),
        handler: new ReadInvoice(),
    )),
    access: new Access(static fn(): Identity => $ana, new Everything(), new Rate()),
    log: new NullLogger(),
    healthy: static fn(): bool => true,
);

/** What the server answers to the request in the first of the two files. */
$answer = static function (Wire $files) use ($server): string {
    rewind($files->input);
    rewind($files->output);
    $server->serve($files);

    return (string) stream_get_contents($files->output, offset: 0);
};

foreach (LANE_WARMUP as $size => $times) {
    $before = Wire::of(Talk::file(), Talk::file());
    fwrite($before->input, request($size));

    for ($i = 0; $i < $times; ++$i) {
        $answer($before);
    }
}

$files = Wire::of(Talk::file(), Talk::file());
fwrite($files->input, $request);
$calls = $passes * intdiv(LANE_KIB, $kib);
$lines = 0;

for ($i = 0; $i < $calls; ++$i) {
    $lines += substr_count($answer($files), '"quantity":2');
}

if ($lines !== $calls * substr_count($request, INVOICE_LINE)) {
    fwrite(STDERR, "The answers to {$calls} calls had {$lines} lines.\n");
    exit(1);
}
