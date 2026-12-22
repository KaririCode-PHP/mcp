<?php

declare(strict_types=1);

// The server of the M0 proof: php server.php speaks MCP 2026-07-28 on its
// standard input and output. It is not the server of kariricode/mcp.

use KaririCode\Mcp\Proof\Codec\Frames;
use KaririCode\Mcp\Proof\Codec\Protocol;
use KaririCode\Mcp\Proof\Codec\StdioServer;
use KaririCode\Mcp\Proof\Codec\Wire;
use KaririCode\Mcp\Proof\Server\DiagnosticTools;

// The standard streams are set apart before anything else is loaded, so that
// not even a failure of the autoloader can write among the messages.
require __DIR__ . '/codec/Wire.php';
$wire = Wire::claim();

ini_set('error_log', 'php://stderr');

require __DIR__ . '/vendor/autoload.php';

$protocol = new Protocol(tools: new DiagnosticTools(), name: 'kariricode-mcp-m0-proof', version: '0.0.0');

new StdioServer(new Frames($wire->input, $wire->output), $protocol)->run();
