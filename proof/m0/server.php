<?php

declare(strict_types=1);

// The server of the proof: php server.php speaks MCP 2026-07-28 on its standard
// input and output, with the codec of src/ and tools that no application has.

use KaririCode\Mcp\Core\Codec\Frames;
use KaririCode\Mcp\Core\Codec\Protocol;
use KaririCode\Mcp\Core\Codec\StdioServer;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Proof\Server\DiagnosticTools;
use KaririCode\Mcp\Proof\Server\ErrorLog;

// The standard streams are set apart before anything else is loaded, so that
// not even a failure of the autoloader can write among the messages.
require __DIR__ . '/../../src/Core/Wire.php';

$wire = Wire::claim();
ini_set('error_log', 'php://stderr');

require __DIR__ . '/vendor/autoload.php';

$log = new ErrorLog();
$protocol = new Protocol(tools: new DiagnosticTools(), log: $log, name: 'kariricode-mcp-m0-proof', version: '0.0.0');

new StdioServer(new Frames($wire->input, $wire->output), $protocol, $log)->run(static fn(): bool => true);
