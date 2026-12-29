<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core\Supervision;

use KaririCode\Mcp\Core\Supervision\ProcessTree;
use KaririCode\Mcp\Core\Supervision\Watch;
use KaririCode\Mcp\Enum\SupervisedEnd;
use KaririCode\Mcp\ValueObject\SupervisorLimits;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The server is the process of the test itself. Nothing is started or ended, so these tests judge the mutants too. */
#[RequiresOperatingSystemFamily('Linux')]
#[RequiresPhpExtension('posix')]
final class WatchTest extends TestCase
{
    #[Test]
    public function theTimeIsOfTheMessageThatIsServed(): void
    {
        $watch = self::watch(callMilliseconds: 60);

        self::assertNull($watch->passed(0));
        usleep(70_000);
        self::assertSame(SupervisedEnd::Time, $watch->passed(0), 'before its first pulse it is starting');

        $watch->idle();
        self::assertNull($watch->passed(0), 'nothing is served');
        $watch->begin();
        self::assertNull($watch->passed(0));
        usleep(40_000);
        $watch->begin();
        usleep(30_000);
        self::assertSame(SupervisedEnd::Time, $watch->passed(0), 'end/drain does not reset the call deadline');
        $watch->idle();
        self::assertNull($watch->passed(0));
        $watch->begin();
        self::assertNull($watch->passed(0), 'a subsequent acknowledged call has its own deadline');
    }

    #[Test]
    public function theBytesHaveTheirLimit(): void
    {
        $watch = self::watch(writtenBytes: 10);

        self::assertNull($watch->passed(10));
        self::assertSame(SupervisedEnd::Writing, $watch->passed(11));
    }

    #[Test]
    public function theProcessesAndTheirMemoryAreCounted(): void
    {
        $watch = self::watch(memoryBytes: 10, processes: 1);

        self::assertNull($watch->inspect([1 => 5, 2 => 5]), 'the server itself is no child');
        self::assertSame(SupervisedEnd::Processes, $watch->inspect([1 => 1, 2 => 1, 3 => 1]));
        self::assertSame(SupervisedEnd::Memory, $watch->inspect([1 => 5, 2 => 6]));
        self::assertSame(SupervisedEnd::Memory, self::watch(memoryBytes: 10)->passed(0), 'it looks for itself');
    }

    /** /proc is not read again at once, and sooner while a message is served. */
    #[Test]
    public function aWatchPausesBetweenTwoLooks(): void
    {
        $watch = self::watch();
        $watch->idle();
        self::assertNull($watch->passed(0));
        self::assertGreaterThan(500_000, $watch->pause());
        self::assertLessThanOrEqual(1_000_000, $watch->pause());

        $watch->begin();
        self::assertSame(10_000, $watch->pause());
        $watch->idle();
        self::assertLessThanOrEqual(50_000, $watch->pause(), 'what a message left behind is looked for soon');
    }

    /** The look at the end of a message counts as one too. */
    #[Test]
    public function aLookOutsideOfItsTurnMovesTheNextOne(): void
    {
        $watch = self::watch();
        $watch->idle();
        self::assertNull($watch->inspect([]));
        self::assertGreaterThan(500_000, $watch->pause());

        $watch->begin();
        self::assertNull($watch->inspect([]));
        $watch->idle();
        self::assertGreaterThan(10_000, $watch->pause());
        self::assertLessThanOrEqual(50_000, $watch->pause());
    }

    #[Test]
    public function aTreeHasItsRootAndWhatThatStarted(): void
    {
        [$self, $parent] = [posix_getpid(), posix_getppid()];
        $members = new ProcessTree($self, 'none')->members();

        self::assertArrayHasKey($self, $members);
        self::assertArrayNotHasKey($parent, $members);
        self::assertGreaterThan(1_000_000, $members[$self], 'PHP has some pages');
        self::assertLessThan(10_000_000_000, $members[$self]);
        self::assertSame([], new ProcessTree(PHP_INT_MAX, 'none', pulse: 1)->members(), 'nobody has this number, this mark or this pulse');
        self::assertSame($parent > 0, array_key_exists($self, new ProcessTree($parent, 'none')->members()), 'without a mark it is there because of its parent');
    }

    private static function watch(int $callMilliseconds = 5_000, int $memoryBytes = PHP_INT_MAX, int $writtenBytes = 1_000, int $processes = 100): Watch
    {
        return new Watch(new SupervisorLimits($callMilliseconds, $memoryBytes, $writtenBytes, $processes), new ProcessTree(posix_getpid(), 'none'));
    }
}
