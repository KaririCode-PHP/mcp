<?php

declare(strict_types=1);

// A server whose one tool does what a tool should not. It belongs under a supervisor.

use KaririCode\Mcp\Core\McpServer;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\ToolRegistry;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Done;
use KaririCode\Mcp\Tests\Support\How;
use KaririCode\Mcp\Tests\Support\Misbehave;
use KaririCode\Mcp\Tests\Support\Rate;
use KaririCode\Mcp\Tests\Support\Records;
use KaririCode\Mcp\Tests\Support\Rights;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\ServerInfo;
use KaririCode\Mcp\ValueObject\ToolInfo;

require __DIR__ . '/../../src/Core/Wire.php';

$wire = Wire::claim();
ini_set('memory_limit', '-1');

require __DIR__ . '/../../vendor/autoload.php';

$log = new Records('php://stderr');
$pid = (string) getenv('MISBEHAVE_PID');

if ($pid !== '') {
    file_put_contents($pid, getmypid());
}

$tool = new ReadingTool(new ToolInfo('misbehave', 'Does what a tool should not.'), TypedObject::of(How::class), TypedObject::of(Done::class), new Misbehave());

new McpServer(new ServerInfo('misbehave', '1.0.0'), new ToolRegistry($tool), new Access(Caller::of(...), new Rights(), new Rate()), $log, static fn(): bool => true)->serve($wire);

// The input ended, and this server does not. Without a supervisor it would sleep on.
if (getenv('MISBEHAVE_END') === 'late') {
    sleep(6);
}

exit(7);
