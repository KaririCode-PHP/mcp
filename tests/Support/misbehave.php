<?php

declare(strict_types=1);

// A server whose one tool does what a tool should not. It belongs under a supervisor.

use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Core\McpServer;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\ToolRegistry;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Context;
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

$context = new Context();
$context->store(Identity::class, Caller::of());
$log = new Records();
$tool = new ReadingTool(new ToolInfo('misbehave', 'Does what a tool should not.'), TypedObject::of(How::class), TypedObject::of(Done::class), new Misbehave());

new McpServer(new ServerInfo('misbehave', '1.0.0'), new ToolRegistry($tool), new Access($context, new Rights(), new Rate()), $log)->serve($wire);

file_put_contents('php://stderr', implode("\n", array_column($log->all, 'message')) . "\n");
exit(7);
