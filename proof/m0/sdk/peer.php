<?php

declare(strict_types=1);

// The client of the official PHP SDK talks to the M0 server over stdio:
//
//     php peer.php [<php of the server>]
//
// The SDK runs in this process and the server in a child of it, so the two
// share no class. The fallback to the legacy handshake is off: the client
// connects only to a server that speaks 2026-07-28.

use Mcp\Client\CancellationTokenInterface;
use Mcp\Client\Client;
use Mcp\Client\Exception\RequestCancelledException;
use Mcp\Client\Exception\RequestException;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\ClientCapabilities;
use Mcp\Schema\Content\AudioContent;
use Mcp\Schema\Content\EmbeddedResource;
use Mcp\Schema\Content\ImageContent;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;

require __DIR__ . '/vendor/autoload.php';

final class AfterSomeTime implements CancellationTokenInterface
{
    private readonly int $at;

    public function __construct(int $milliseconds)
    {
        $this->at = hrtime(true) + $milliseconds * 1_000_000;
    }

    public function isCancellationRequested(): bool
    {
        return hrtime(true) >= $this->at;
    }
}

$php = $argv[1] ?? 'php';
$simple = 'This is a simple text response for testing.';
$passed = 0;
$failed = 0;
$check = static function (string $name, bool $condition, mixed $seen = null) use (&$passed, &$failed): void {
    $condition ? ++$passed : ++$failed;

    if (!$condition) {
        echo '  FAIL ', $name, ': ', var_export($seen, true), "\n";
    }
};
$connect = static function (ClientCapabilities $capabilities) use ($php): Client {
    $client = Client::builder()
        ->setClientInfo('m0-peer', '1.0.0')
        ->setFallbackProtocolVersion(null)
        ->setCapabilities($capabilities)
        ->setMaxRetries(0)
        ->setRequestTimeout(20)
        ->build();
    $client->connect(new StdioTransport($php, [dirname(__DIR__) . '/server.php']));

    return $client;
};
$text = static function (CallToolResult $result): ?string {
    $block = $result->content[0] ?? null;

    return $block instanceof TextContent && is_string($block->text) ? $block->text : null;
};
$refusal = static function (callable $call): int|string {
    try {
        $call();
    } catch (RequestException $refused) {
        return $refused->getCode();
    }

    return 'no refusal';
};

$client = $connect(new ClientCapabilities());
$check('the discovery settles the revision', $client->getProtocolVersion()?->value === '2026-07-28', $client->getProtocolVersion());
$check('the server says who it is', $client->getServerInfo()?->name === 'kariricode-mcp-m0-proof', $client->getServerInfo());
$check('it offers tools and nothing else', $client->getServerCapabilities()?->tools === true && $client->getServerCapabilities()->resources !== true && $client->getServerCapabilities()->prompts !== true, $client->getServerCapabilities());

$listed = $client->listTools();
$names = array_map(static fn(object $tool): string => $tool->name, $listed->tools);
$check('every tool is listed on one page', count($names) === 16 && $listed->nextCursor === null, $names);

$answer = $client->callTool('test_simple_text');
$check('a text', !$answer->isError && $text($answer) === $simple, $answer);
$check('an image', $client->callTool('test_image_content')->content[0] instanceof ImageContent);
$check('an audio clip', $client->callTool('test_audio_content')->content[0] instanceof AudioContent);
$check('a resource', $client->callTool('test_embedded_resource')->content[0] instanceof EmbeddedResource);
$check('three kinds at once', array_map(static fn(object $block): string => $block::class, $client->callTool('test_multiple_content_types')->content) === [TextContent::class, ImageContent::class, EmbeddedResource::class]);
$check('an error of the tool is a result', $client->callTool('test_error_handling')->isError);

$arguments = ['text' => "a\nb é 😀", 'integer' => 9007199254740991, 'float' => 0.1, 'list' => [1, 'two', null, true], 'map' => ['b' => 1, 'a' => ['x' => 'y']]];
$echo = $client->callTool('proof_echo', $arguments)->structuredContent;
$sorted = static function (mixed $value) use (&$sorted): mixed {
    if (!is_array($value)) {
        return $value;
    }

    array_is_list($value) || ksort($value);

    return array_map($sorted, $value);
};
$check('arguments come back with their values and types', $sorted($echo) === $sorted($arguments), $echo);

$progress = [];
$client->callTool('test_tool_with_progress', [], static function (float $done, ?float $total) use (&$progress): void {
    $progress[] = [$done, $total];
});
$check('progress reaches the caller', $progress === [[0.0, 100.0], [50.0, 100.0], [100.0, 100.0]], $progress);

$check('an unknown tool is invalid params', $refusal(static fn() => $client->callTool('no_such_tool')) === -32602);
$check('a tool that throws is an internal error', $refusal(static fn() => $client->callTool('proof_throws')) === -32603);
$check('an undeclared capability is refused', $refusal(static fn() => $client->callTool('test_missing_capability')) === -32021);
$check('a method the server does not have', $refusal(static fn() => $client->listResources()) === -32601);
$check('a tool that prints does not break the channel', $text($client->callTool('proof_prints')) === 'Printed.');

$started = hrtime(true);
try {
    $client->callTool(name: 'proof_waits', cancellation: new AfterSomeTime(100));
    $check('a call can be cancelled', false, 'it was answered');
} catch (RequestCancelledException) {
    $check('a call can be cancelled', hrtime(true) - $started < 2_000_000_000);
}
$check('and the next one is served', $text($client->callTool('test_simple_text')) === $simple && hrtime(true) - $started < 3_000_000_000, (hrtime(true) - $started) / 1e9);

$own = 0;
foreach (range(1, 500) as $call) {
    $own += $client->callTool('proof_echo', ['call' => $call])->structuredContent === ['call' => $call] ? 1 : 0;
}
$check('500 calls on one connection keep their answers', $own === 500, $own);
$client->disconnect();
$check('the client disconnects', !$client->isConnected());

$sampling = $connect(new ClientCapabilities(sampling: true));
$check('a declared capability is accepted', $text($sampling->callTool('test_missing_capability')) === 'The client declares sampling.');
$sampling->disconnect();

printf("mcp/sdk 0.10.0 on PHP %s: %d checks passed, %d failed.\n", PHP_VERSION, $passed, $failed);
exit($failed === 0 ? 0 : 1);
