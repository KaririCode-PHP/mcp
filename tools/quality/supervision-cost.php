<?php

declare(strict_types=1);

/*
 * What a supervisor adds to a call: the time of one tools/call without
 * mcp-supervise and with it, on this host as it is and with more processes.
 * The tool does nothing, so the time is that of the server and its supervisor.
 *
 * usage: php tools/quality/supervision-cost.php [<more processes>...]
 */

namespace KaririCode\Mcp\Quality;

use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Program;
use LogicException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const CALLS = 1_000;

/**
 * @param list<string> $command the program that a client starts
 *
 * @return float the milliseconds of the call in the middle
 */
function median(array $command): float
{
    $program = new Program($command);
    $line = Desk::line('misbehave', '{"how":"behave"}');
    $times = [];

    for ($call = 0; $call < CALLS; ++$call) {
        $started = hrtime(true);
        $program->write($line);

        if ($program->line() === null) {
            throw new LogicException('The server ended: ' . $program->end());
        }

        $times[] = (hrtime(true) - $started) / 1_000_000;
    }

    $program->end();
    sort($times);

    return $times[intdiv(CALLS, 2)];
}

$server = [PHP_BINARY, dirname(__DIR__, 2) . '/tests/Support/misbehave.php'];
$supervisor = [PHP_BINARY, dirname(__DIR__, 2) . '/bin/mcp-supervise', '--call-seconds=30', '--memory-mib=512', '--written-mib=8', '--processes=0', '--'];
$more = [];

echo 'PHP ', PHP_VERSION, ', the median of ', CALLS, " calls in milliseconds\n";
echo "processes | without | with a supervisor\n";

try {
    foreach ([0, ...array_map(intval(...), array_slice($argv, 1))] as $number) {
        while (count($more) < $number) {
            // They end by themselves when nobody ends them.
            $more[] = proc_open(['sleep', '600'], [], $none);
        }

        $processes = glob('/proc/[0-9]*', GLOB_ONLYDIR);
        printf("%9d | %7.2f | %.2f\n", count($processes === false ? [] : $processes), median($server), median([...$supervisor, ...$server]));
    }
} finally {
    foreach (array_filter($more, is_resource(...)) as $sleeper) {
        proc_terminate($sleeper, SIGKILL);
        proc_close($sleeper);
    }
}
