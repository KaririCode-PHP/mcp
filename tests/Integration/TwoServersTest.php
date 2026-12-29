<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use KaririCode\Mcp\Tests\Support\Answer;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Program;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * KC-AI-007-R04 with two servers on one database. Both get the same call. The
 * first one holds the key in its transaction, so the second one waits, and
 * what it could count on is gone when it goes on.
 *
 * SQLite is always there. PostgreSQL, and MySQL or MariaDB, are the databases
 * whose DSNs are in MCP_PGSQL and MCP_MYSQL, for the users in MCP_PGSQL_USER
 * and MCP_MYSQL_USER; without a DSN these tests are skipped.
 */
#[Group('fail-closed')]
final class TwoServersTest extends TestCase
{
    private const string ARGUMENTS = '{"customer":"Bia","total":2500}';

    /** The directory of this test, with one of its own for each server. */
    private string $place = '';

    /** The schema of this test in a database server, so that no table of another one is touched. */
    private string $schema = '';

    private string $driver = 'sqlite';

    /** @var list<Program> */
    private array $servers = [];

    protected function setUp(): void
    {
        $this->place = sys_get_temp_dir() . '/mcp-two-' . bin2hex(random_bytes(6));
        mkdir($this->place);
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            $server->end();
        }

        if ($this->schema !== '') {
            $this->administrator()->exec("DROP SCHEMA {$this->schema}" . ($this->driver === 'pgsql' ? ' CASCADE' : ''));
        }

        foreach ([...self::files("{$this->place}/*/*"), ...self::files("{$this->place}/*.db*")] as $file) {
            unlink($file);
        }

        array_map(rmdir(...), [...self::files("{$this->place}/*"), $this->place]);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function losses(): iterable
    {
        foreach (['sqlite' => 'SQLite', 'pgsql' => 'PostgreSQL', 'mysql' => 'MySQL or MariaDB'] as $driver => $name) {
            foreach (['no-right' => 'the right', 'no-role' => 'the role'] as $loss => $what) {
                yield "{$name}: {$what} goes, and the key is new" => [$driver, $loss, false];
                yield "{$name}: {$what} goes, and there is a stored result" => [$driver, $loss, true];
            }
        }
    }

    #[Test]
    #[DataProvider('losses')]
    public function aServerThatWaitedDoesNothingForACallerWithoutTheRight(string $driver, string $loss, bool $stored): void
    {
        [$first, $second] = $this->oneWaitsForTheOther($driver);

        $this->takeAway($loss);
        $this->endTheTransactionOfTheFirst($first, $stored);

        $answer = Answer::read((string) $second->line());
        self::assertTrue($answer->isRefusal());
        self::assertSame('The caller may not make this call.', $answer->text());
        self::assertNull($answer->state());
        self::assertSame("yes\nno\n", $this->decisions(), 'the first yes was older than the wait');
        self::assertSame($stored ? [1, 1] : [0, 0], $this->left(), 'only what the first server committed');
    }

    /** SQLite has one writer, so a claim waits there for whoever takes the right away too. */
    #[Test]
    public function aServerThatWaitedForTheLossOfTheRightDoesNothing(): void
    {
        $server = $this->server($this->database('sqlite'), 'second');
        $administrator = $this->connection();
        $administrator->exec('BEGIN IMMEDIATE');
        $administrator->exec('DELETE FROM rights');

        $server->write(Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY));
        $this->waitFor('second/decisions');
        self::assertTrue($server->isSilent(0.2), 'it waits for the lock of the database');
        $administrator->exec('COMMIT');

        self::assertSame('The caller may not make this call.', Answer::read((string) $server->line())->text());
        self::assertSame("yes\nno\n", $this->decisions());
        self::assertSame([0, 0], $this->left());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function databases(): iterable
    {
        foreach (['sqlite' => 'SQLite', 'pgsql' => 'PostgreSQL', 'mysql' => 'MySQL or MariaDB'] as $driver => $name) {
            yield "{$name}: the key is new" => [$driver, false];
            yield "{$name}: there is a stored result" => [$driver, true];
        }
    }

    #[Test]
    #[DataProvider('databases')]
    public function aServerThatWaitedDoesNothingForACancelledCall(string $driver, bool $stored): void
    {
        [$first, $second] = $this->oneWaitsForTheOther($driver);

        $second->write(Desk::cancel());
        $this->endTheTransactionOfTheFirst($first, $stored);

        $second->write(Desk::request('server/discover', id: 7));
        self::assertSame(7, Answer::read((string) $second->line())->at('id'), 'the cancelled call has no answer');
        self::assertSame("yes\n", $this->decisions(), 'nobody has to decide it again');
        self::assertSame($stored ? [1, 1] : [0, 0], $this->left());
    }

    /** What the tests above take away was enough before. */
    #[Test]
    #[DataProvider('databases')]
    public function aServerThatWaitedGoesOnForACallerThatKeptItsRight(string $driver, bool $stored): void
    {
        [$first, $second] = $this->oneWaitsForTheOther($driver);

        $result = $this->endTheTransactionOfTheFirst($first, $stored);

        $answer = Answer::read((string) $second->line());
        self::assertTrue($answer->isAnswer());
        self::assertSame("yes\nyes\n", $this->decisions());
        self::assertSame([1, 1], $this->left(), 'one effect, of the first server or of the second');

        if ($stored) {
            self::assertSame($result->message, $answer->message);
        }
    }

    /**
     * Two servers with the same call: the effect of the first one is done and
     * not committed, and the second one was told yes and waits for the key.
     *
     * @return array{Program, Program}
     */
    private function oneWaitsForTheOther(string $driver): array
    {
        $environment = $this->database($driver);
        $first = $this->server([...$environment, 'DESK_HOLDS' => '1'], 'first');
        $second = $this->server($environment, 'second');
        $call = Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY);

        $first->write($call);
        $this->waitFor('first/held');
        $second->write($call);
        $this->waitFor('second/decisions');
        self::assertTrue($second->isSilent(0.2), 'it waits for the transaction of the first server');

        return [$first, $second];
    }

    /**
     * The role goes where the host finds the caller. The right is a row in the
     * database of the servers, and each server reads it through the connection
     * of its transaction. While the first one writes in SQLite nobody else can,
     * so there it goes in a file too.
     */
    private function takeAway(string $loss): void
    {
        if ($loss === 'no-right' && $this->driver !== 'sqlite') {
            self::assertSame(1, $this->connection()->exec('DELETE FROM rights'));
        } else {
            touch("{$this->place}/second/{$loss}");
        }
    }

    private function endTheTransactionOfTheFirst(Program $first, bool $stored): Answer
    {
        touch("{$this->place}/first/" . ($stored ? 'commit' : 'refuse'));
        $answer = Answer::read((string) $first->line());
        self::assertSame($stored, $answer->isAnswer());

        return $answer;
    }

    /**
     * @param array<string, string> $environment
     */
    private function server(array $environment, string $name): Program
    {
        mkdir("{$this->place}/{$name}");
        $server = Program::server([...$environment, 'DESK_PLACE' => "{$this->place}/{$name}"]);
        $this->servers[] = $server;
        $server->write(Desk::request('server/discover', id: 9));
        self::assertSame(9, Answer::read((string) $server->line())->at('id'), 'it is there, and so are its tables');

        return $server;
    }

    /**
     * @return array<string, string> where the servers find the database
     */
    private function database(string $driver): array
    {
        $this->driver = $driver;

        if ($driver !== 'sqlite') {
            if (self::variable($driver) === '') {
                self::markTestSkipped('MCP_' . strtoupper($driver) . ' names no database');
            }

            $schema = 'mcp_' . bin2hex(random_bytes(6));
            $this->administrator()->exec("CREATE SCHEMA {$schema}");
            $this->schema = $schema;
        }

        $this->connection()->exec('CREATE TABLE rights AS SELECT 1 AS granted');

        return ['DESK_DATABASE' => $this->dsn(), 'DESK_USER' => self::variable($driver, '_USER')];
    }

    /** A connection that sees the schema of this test only when it names it. */
    private function administrator(): PDO
    {
        return new PDO(self::variable($this->driver), self::variable($this->driver, '_USER'), options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** A connection to the database of the servers. */
    private function connection(): PDO
    {
        return new PDO($this->dsn(), self::variable($this->driver, '_USER'), options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** The file of SQLite, or the same database server with the schema of this test as the place of its tables. */
    private function dsn(): string
    {
        $dsn = self::variable($this->driver);

        return match ($this->driver) {
            'sqlite' => "sqlite:{$this->place}/desk.db",
            'pgsql' => "{$dsn};options='-c search_path={$this->schema}'",
            default => (string) preg_replace('/(?<=;|:)dbname=[^;]*/', "dbname={$this->schema}", $dsn),
        };
    }

    private static function variable(string $driver, string $of = ''): string
    {
        return (string) getenv('MCP_' . strtoupper($driver) . $of);
    }

    /**
     * @return list<int> the invoices and the keys that are committed
     */
    private function left(): array
    {
        $pdo = $this->connection();

        return array_map(static function (string $table) use ($pdo): int {
            $rows = $pdo->query("SELECT COUNT(*) FROM {$table}");

            return $rows === false ? -1 : (int) $rows->fetchColumn();
        }, ['invoices', 'idempotency_keys']);
    }

    private function decisions(): string
    {
        return (string) file_get_contents("{$this->place}/second/decisions");
    }

    private function waitFor(string $file): void
    {
        $end = microtime(true) + 20.0;

        while (!is_file("{$this->place}/{$file}")) {
            if (microtime(true) > $end) {
                throw new LogicException("{$file} is not there in time.");
            }

            usleep(5_000);
        }
    }

    /**
     * @return list<string>
     */
    private static function files(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }
}
