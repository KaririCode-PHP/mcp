<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Program;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * REUSE-NEG-05: the client repeats a call after the server died. Both servers
 * are processes of their own, and all they share is the database.
 */
#[Group('fail-closed')]
#[RequiresPhpExtension('posix')]
final class RestartTest extends TestCase
{
    private const string ARGUMENTS = '{"customer":"Bia","total":2500}';

    private string $file = '';

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'mcp-');
    }

    protected function tearDown(): void
    {
        $files = glob($this->file . '*');
        array_map(unlink(...), $files === false ? [] : $files);
    }

    #[Test]
    public function aServerThatDiesAfterTheCommitLeavesTheResultForTheRepeatedCall(): void
    {
        self::assertNull($this->call(self::ARGUMENTS, dies: 'after-commit'), 'the first server never answers');
        self::assertSame(1, $this->desk()->rows('invoices'), 'and its effect is there');

        $repeated = $this->call(self::ARGUMENTS);

        self::assertNotNull($repeated);
        self::assertFalse($repeated->isRefusal());
        self::assertSame(['customer' => 'Bia', 'id' => 1, 'total' => 2500], $repeated->at('result', 'structuredContent'));
        self::assertSame(1, $this->desk()->rows('invoices'), 'nothing ran again');
    }

    #[Test]
    public function aServerThatDiesBeforeTheCommitLeavesNothing(): void
    {
        self::assertNull($this->call(self::ARGUMENTS, dies: 'before-commit'));
        self::assertSame([0, 0], [$this->desk()->rows('invoices'), $this->desk()->rows('idempotency_keys')]);

        $repeated = $this->call(self::ARGUMENTS);

        self::assertNotNull($repeated);
        self::assertFalse($repeated->isRefusal());
        self::assertSame(1, $this->desk()->rows('invoices'), 'the repeated call is the first one that runs');
    }

    private function call(string $arguments, string $dies = 'never'): ?Answer
    {
        $server = Program::server(['DESK_DATABASE' => 'sqlite:' . $this->file, 'DESK_DIES' => $dies]);
        $server->write(Desk::line('open_invoice', $arguments, Desk::KEY));
        $line = $server->line();
        $server->end();

        return $line === null ? null : Answer::read($line);
    }

    private function desk(): Desk
    {
        return new Desk(database: 'sqlite:' . $this->file);
    }
}
