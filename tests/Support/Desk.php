<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Contract\Security\Identity;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Mcp\Contract\Tool;
use KaririCode\Mcp\Core\ChangingTool;
use KaririCode\Mcp\Core\McpServer;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\ToolRegistry;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Integration\Idempotency\OnceInTransaction;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Mcp\ValueObject\Recorded;
use KaririCode\Mcp\ValueObject\ServerInfo;
use KaririCode\Mcp\ValueObject\ToolInfo;
use LogicException;
use PDO;

/**
 * A server with three tools over SQLite, and the client that talks to it. Each
 * say() is a server of its own on the same database, as after a restart.
 */
final class Desk
{
    public const string KEY = 'open-one-invoice-for-bia';

    /** The type of a number that the database gives, by its driver. */
    private const array NUMBERS = ['sqlite' => 'INTEGER', 'pgsql' => 'SERIAL', 'mysql' => 'INTEGER AUTO_INCREMENT'];

    public readonly PDO $pdo;

    public readonly Rights $rights;

    public readonly Records $log;

    /** Who the host says that the caller is, each time that the server asks. */
    public ?Identity $caller;

    public readonly OpenInvoice $openInvoice;

    public readonly FindInvoice $findInvoice;

    public readonly WriteReport $writeReport;

    public readonly PdoStore $store;

    /** The same store, for what happens while a claim waits. */
    public readonly WaitingStore $claims;

    /** What happens when a transaction is over and its answer is not sent yet. */
    public ?Closure $afterCommit = null;

    /** @var Closure(): ?Identity|null how the host finds the caller, when it is not $caller */
    public ?Closure $identity = null;

    public readonly Clock $clock;

    public readonly Idempotency $idempotency;

    /**
     * @param list<Tool>        $more       tools beside the three
     * @param class-string<PDO> $connection
     */
    public function __construct(
        ?Identity $caller = null,
        string $database = 'sqlite::memory:',
        public Rate $rate = new Rate(),
        public Limits $limits = new Limits(),
        private readonly array $more = [],
        string $connection = PDO::class,
        ?string $user = null,
    ) {
        $this->pdo = new $connection($database, $user, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $driver = strstr($database, ':', true);
        assert(isset(self::NUMBERS[$driver]));
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS invoices (id ' . self::NUMBERS[$driver] . ' PRIMARY KEY, tenant TEXT NOT NULL, customer TEXT NOT NULL, total INTEGER NOT NULL)');
        $this->pdo->exec(str_replace('CREATE TABLE', 'CREATE TABLE IF NOT EXISTS', PdoStore::createTable($driver)));
        $this->clock = new Clock();
        $this->store = new PdoStore($this->pdo, clock: $this->clock);
        $this->claims = new WaitingStore($this->store);
        $this->idempotency = new Idempotency($this->claims);
        $this->rights = new Rights();
        $this->log = new Records();
        $this->caller = $caller ?? Caller::of();
        $this->openInvoice = new OpenInvoice($this->pdo);
        $this->findInvoice = new FindInvoice($this->pdo);
        $this->writeReport = new WriteReport();
    }

    public function server(): McpServer
    {
        return new McpServer(
            info: new ServerInfo('invoices', '1.0.0'),
            tools: $this->tools(),
            access: $this->access(),
            log: $this->log,
            healthy: fn(): bool => !$this->pdo->inTransaction(),
            limits: $this->limits,
        );
    }

    public function tools(): ToolRegistry
    {
        return new ToolRegistry(
            new ReadingTool(new ToolInfo('find_invoice', 'Finds one invoice.'), TypedObject::of(InvoiceNumber::class), TypedObject::of(Invoice::class), $this->findInvoice),
            new ChangingTool(new ToolInfo('open_invoice', 'Opens an invoice.'), TypedObject::of(NewInvoice::class), TypedObject::of(Invoice::class), $this->once()),
            new ReadingTool(new ToolInfo('tenant_report', 'Counts the invoices of a tenant.'), TypedObject::of(ReportOf::class), TypedObject::of(Report::class), $this->writeReport),
            ...$this->more,
        );
    }

    public function access(): Access
    {
        return new Access(fn(): ?Identity => $this->identity === null ? $this->caller : ($this->identity)(), $this->rights, $this->rate);
    }

    /**
     * @return OnceInTransaction<NewInvoice, Invoice>
     */
    private function once(): OnceInTransaction
    {
        return new OnceInTransaction($this->openInvoice, $this->idempotency, $this->transaction(...));
    }

    /**
     * @param Closure(): Recorded $work
     */
    private function transaction(Closure $work): Recorded
    {
        $recorded = $this->store->transactional($work);

        if ($this->afterCommit !== null) {
            ($this->afterCommit)();
        }

        return $recorded;
    }

    /**
     * What the server answers to these bytes, after which the input ends.
     *
     * @return list<Answer>
     */
    public function hear(string $bytes): array
    {
        [$input, $output] = [self::file(), self::file()];
        fwrite($input, $bytes);
        rewind($input);
        $this->server()->serve(Wire::of($input, $output));
        rewind($output);

        return array_map(Answer::read(...), explode("\n", rtrim((string) stream_get_contents($output), "\n")));
    }

    /**
     * @return resource
     */
    private static function file(): mixed
    {
        $file = tmpfile();

        return $file === false ? throw new LogicException('There is no temporary file.') : $file;
    }

    public function say(string $line): Answer
    {
        $answers = $this->hear($line . "\n");

        return count($answers) === 1 ? $answers[0] : throw new LogicException(count($answers) . ' answers to one message');
    }

    /** The answer to one call. */
    public function call(string $tool, string $arguments, ?string $key = null): Answer
    {
        return $this->say(self::line($tool, $arguments, $key));
    }

    /** One tools/call, as a client writes it. */
    public static function line(string $tool, string $arguments, ?string $key = null, int $id = 1): string
    {
        $extension = $key === null ? '{}' : '{"extensions":{"org.kariricode/idempotency":{}}}';
        $member = $key === null ? '' : ',"org.kariricode/idempotencyKey":' . json_encode($key, JSON_THROW_ON_ERROR);

        return self::request('tools/call', '"name":' . json_encode($tool, JSON_THROW_ON_ERROR) . ',"arguments":' . $arguments, $extension, $member, $id);
    }

    /** The notification that cancels the request with this id. */
    public static function cancel(int $id = 1): string
    {
        return '{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":' . $id . '}}';
    }

    public static function request(string $method, string $params = '', string $capabilities = '{}', string $meta = '', int $id = 1): string
    {
        $all = '"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":' . $capabilities . $meta . '}';

        return '{"jsonrpc":"2.0","id":' . $id . ',"method":' . json_encode($method, JSON_THROW_ON_ERROR) . ',"params":{' . ($params === '' ? '' : $params . ',') . $all . '}}';
    }

    /** How many rows a table has. */
    public function rows(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM {$table}");

        return $count === false ? -1 : (int) $count->fetchColumn();
    }
}
