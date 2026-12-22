<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\ValueObject\Invocation;
use LogicException;

/**
 * Does what a tool should not do, one thing at a time.
 *
 * @implements ToolHandler<How, Done>
 */
final class Misbehave implements ToolHandler
{
    /** @var list<resource> a child whose handle is lost is waited for */
    public array $children = [];

    public function handle(object $input, Invocation $invocation): Done
    {
        match ($input->how) {
            'behave' => null,
            'nap' => usleep(100_000),
            'hang' => $this->hang(),
            'sleep' => sleep(1_000),
            'eat' => $this->eat(),
            'let a child eat' => $this->child([PHP_BINARY, '-d', 'memory_limit=-1', '-r', '$all = []; while (true) { $all[] = str_repeat("x", 1 << 20); usleep(500); }']),
            'write a little' => $this->write(600_000),
            'write without end' => $this->write(PHP_INT_MAX),
            'print without end' => $this->print(),
            'start three' => array_map(fn(): null => $this->child(['sleep', $input->mark]), range(1, 3)),
            'start three without an environment' => array_map(fn(): null => $this->child(['sleep', $input->mark], []), range(1, 3)),
            'leave a daemon' => exec("setsid sleep {$input->mark} >/dev/null 2>&1 &"),
            'leave a daemon without an environment' => exec("env -i setsid sleep {$input->mark} >/dev/null 2>&1 &"),
            'leave a child on the streams' => exec("sleep {$input->mark} >/dev/null 2>&1 &"),
            default => throw new LogicException($input->how),
        };

        if ($input->how === 'let a child eat') {
            sleep(1_000);
        }

        return new Done();
    }

    private function hang(): never
    {
        while (true) {
            hrtime(true);
        }
    }

    private function eat(): never
    {
        for ($eaten = ''; ; $eaten .= str_repeat('x', 1 << 20)) {
            usleep(500);
        }
    }

    private function write(int $bytes): void
    {
        for ($written = 0; $written < $bytes; $written += 6_000) {
            file_put_contents('php://stderr', str_repeat('x', 5_999) . "\n");
        }
    }

    private function print(): never
    {
        while (true) {
            echo str_repeat('x', 5_999), "\n";
        }
    }

    /**
     * @param list<string>               $command
     * @param array<string, string>|null $environment
     */
    private function child(array $command, ?array $environment = null): null
    {
        $child = proc_open($command, [], $pipes, env_vars: $environment);
        $this->children[] = is_resource($child) ? $child : throw new LogicException('No child.');

        return null;
    }
}
