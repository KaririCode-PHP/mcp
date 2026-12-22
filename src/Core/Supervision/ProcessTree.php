<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Supervision;

/**
 * A process and everything that it started, found in /proc. A process belongs
 * to the tree when its parent does, or when it has the mark that the first one
 * got in its environment: a daemon leaves its parent, and keeps the mark. Once
 * in the tree, it stays there until it ends.
 *
 * Preconditions: Linux; the processes are of the same user.
 *
 * Thread-safety: belongs to one supervisor.
 *
 * Side effects: members() reads /proc; kill() ends every member.
 *
 * Example:
 *
 *     $tree = new ProcessTree($pid, $mark);
 *     array_sum($tree->members());   // the resident bytes of all of them
 *
 * References: ADR-006; proc(5).
 *
 * @internal
 */
final class ProcessTree
{
    /** The variable that holds the mark. */
    public const string VARIABLE = 'KARIRICODE_MCP_SUPERVISED';

    /** The end of the longest wait for processes that were killed: 5 s. */
    private const int PATIENCE = 5_000_000_000;

    /** What /proc/<pid>/stat has behind the name of the program, which may have a parenthesis of its own. */
    private const string STAT = '/\A\d+ \(.*\) (?<state>\S) (?<parent>\d+) (?:\S+ ){17}(?<start>\d+) \S+ (?<pages>\d+)/s';

    /** @var array<string, bool> whether a process belongs here, by its number and its start */
    private array $known = [];

    private readonly int $page;

    public function __construct(
        private readonly int $root,
        private readonly string $mark,
    ) {
        $this->page = posix_sysconf(POSIX_SC_PAGESIZE);
    }

    /**
     * @return array<int, int> the resident bytes of each process that lives, by its number
     *
     * @phpstan-impure
     */
    public function members(): array
    {
        [$processes, $known] = [self::processes(), []];
        $inside = array_filter(array: $processes, callback: fn(array $process, int $pid): bool => $pid === $this->root || $this->belongs($pid, $process['start']), mode: ARRAY_FILTER_USE_BOTH);

        // A child that got another environment has no mark, but it has a parent.
        do {
            $before = count($inside);
            $inside += array_filter($processes, static fn(array $process): bool => array_key_exists($process['parent'], $inside));
        } while (count($inside) > $before);

        foreach ($processes as $pid => $process) {
            $known["{$pid}:{$process['start']}"] = array_key_exists($pid, $inside);
        }

        $this->known = $known;

        return array_map(fn(array $process): int => $process['pages'] * $this->page, $inside);
    }

    /**
     * Ends every member. They are stopped first, so that none starts another
     * one while the rest is killed.
     */
    public function kill(): void
    {
        $end = hrtime(true) + self::PATIENCE;
        $stopped = [];

        do {
            $before = count($stopped);
            $stopped += $this->signal(SIGSTOP);
        } while (count($stopped) > $before);

        while ($this->signal(SIGKILL) !== [] && hrtime(true) < $end) {
            usleep(1_000);
        }
    }

    /**
     * @return array<int, int>
     */
    private function signal(int $signal): array
    {
        $members = $this->members();

        foreach (array_keys($members) as $pid) {
            posix_kill($pid, $signal);
        }

        return $members;
    }

    private function belongs(int $pid, string $start): bool
    {
        return $this->known["{$pid}:{$start}"] ?? str_contains("\0" . (string) @file_get_contents("/proc/{$pid}/environ"), "\0" . self::VARIABLE . "={$this->mark}\0");
    }

    /**
     * Every process that has not ended.
     *
     * @return array<int, array{parent: int, start: string, pages: int}>
     */
    private static function processes(): array
    {
        $processes = [];

        foreach ((array) scandir('/proc') as $name) {
            $stat = is_string($name) && ctype_digit($name) ? @file_get_contents("/proc/{$name}/stat") : false;

            if ($stat !== false && preg_match(pattern: self::STAT, subject: $stat, matches: $found) === 1 && !in_array(needle: $found['state'], haystack: ['Z', 'X'], strict: true)) {
                $processes[(int) $name] = ['parent' => (int) $found['parent'], 'start' => $found['start'], 'pages' => (int) $found['pages']];
            }
        }

        return $processes;
    }
}
