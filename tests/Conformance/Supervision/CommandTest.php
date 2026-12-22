<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance\Supervision;

use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Program;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * bin/mcp-supervise, as a client starts it in the place of the server.
 */
#[Group('fail-closed')]
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('posix')]
final class CommandTest extends TestCase
{
    private const array LIMITS = ['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--processes=0'];

    #[Test]
    public function aClientTalksToTheServerBehindIt(): void
    {
        $program = self::supervised('misbehave.php');

        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        $line = $program->line();
        $errors = $program->end();

        self::assertNotNull($line);
        self::assertTrue(Answer::read($line)->at('result', 'structuredContent', 'done'));
        self::assertSame("MCP tool call\n", $errors);
        self::assertSame(7, $program->exitCode());
    }

    #[Test]
    public function aLimitIsSaidOnStandardError(): void
    {
        $program = self::supervised('misbehave.php');

        $program->write(Desk::line('misbehave', '{"how":"hang"}'));

        self::assertNull($program->line());
        self::assertSame("mcp-supervise: the server passed its limit of time, so it was ended with all that it started\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /**
     * REUSE-NEG-05 once more, with the end that the supervisor makes: the
     * server hangs after the commit and never answers, and the next one has the
     * result.
     */
    #[Test]
    public function aSupervisedEndLosesNoEffect(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mcp-');

        try {
            $call = Desk::line('open_invoice', '{"customer":"Bia","total":2500}', Desk::KEY);
            $first = self::supervised('server.php', ['DESK_DATABASE' => "sqlite:{$file}", 'DESK_DIES' => 'hang-after-commit']);
            $first->write($call);
            self::assertNull($first->line());
            $first->end();
            self::assertSame(1, $first->exitCode());

            $second = self::supervised('server.php', ['DESK_DATABASE' => "sqlite:{$file}"]);
            $second->write($call);
            $line = $second->line();
            $second->end();

            self::assertNotNull($line);
            self::assertSame(1, Answer::read($line)->at('result', 'structuredContent', 'id'));
            self::assertSame(1, new Desk(database: "sqlite:{$file}")->rows('invoices'));
        } finally {
            $files = glob("{$file}*");
            array_map(unlink(...), $files === false ? [] : $files);
        }
    }

    #[Test]
    #[RequiresPhpExtension('pcntl')]
    public function aHostThatStopsItStopsTheServerToo(): void
    {
        $program = self::supervised('misbehave.php');
        $program->write(Desk::line('misbehave', '{"how":"behave"}'));
        $program->line();

        $program->signal(SIGTERM);

        self::assertNull($program->line());
        $program->end();
        self::assertSame(1, $program->exitCode());
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[TestWith([[]])]
    #[TestWith([['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--', PHP_BINARY]])]
    #[TestWith([['--call-seconds=soon', '--memory-mib=512', '--written-mib=8', '--processes=0', '--', PHP_BINARY]])]
    #[TestWith([['--call-seconds=1', '--memory-mib=512', '--written-mib=8', '--processes=0']])]
    public function everyLimitHasToBeGiven(array $arguments): void
    {
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...$arguments]);

        self::assertStringStartsWith('usage: mcp-supervise', $program->end());
        self::assertSame(64, $program->exitCode());
    }

    #[Test]
    public function aLimitOutOfItsRangeIsRefused(): void
    {
        $program = new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', '--call-seconds=0', '--memory-mib=1', '--written-mib=1', '--processes=0', '--', PHP_BINARY]);

        self::assertSame("mcp-supervise: [MCP_5602] callMilliseconds goes from 1 to 86400000.\n", $program->end());
        self::assertSame(1, $program->exitCode());
    }

    /**
     * @param array<string, string> $environment
     */
    private static function supervised(string $server, array $environment = []): Program
    {
        return new Program([PHP_BINARY, __DIR__ . '/../../../bin/mcp-supervise', ...self::LIMITS, '--', PHP_BINARY, __DIR__ . "/../../Support/{$server}"], $environment);
    }
}
