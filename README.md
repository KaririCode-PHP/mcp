# KaririCode MCP

[![CI](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Status](https://img.shields.io/badge/status-slice%20M1%20in%20review-orange)](#limits)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20target-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20target-blue)](SECURITY.md)
[![Spec target](https://img.shields.io/badge/Spec%20review%20target-4.10.3-blue)](https://github.com/KaririCode-PHP/specification/tree/v4.10.3)


A Model Context Protocol server candidate for a PHP application over stdio:
closed schemas from host-defined types, host-owned authorization and
transaction-bound replay control.

A server may restart while a call is in flight. The M1 candidate validates
arguments and asks the application's authority before a call or replay.
The durable key, result and any cooperating database change share the same
transaction; an unknown outcome is not evidence that an external effect did
not occur.

**Status: M0 codec and M1 runtime development candidate, in review.**
[PR #12](https://github.com/KaririCode-PHP/mcp/pull/12) contains the development
runtime and evidence. No admitted release, ARFA level or ASVS level exists;
the API can still change. No claim of exactly-once external effects or
production readiness is made.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Tools with an effect](#tools-with-an-effect)
- [Call a tool in the same process](#call-a-tool-in-the-same-process)
- [The supervisor](#the-supervisor)
- [The log](#the-log)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

- It implements the reviewed subset of revision `2026-07-28` over stdio, with `server/discover`, `tools/list` and `tools/call`.
- The two types of a tool are PHP classes. The schemas that it publishes come from them, are closed at every depth, and
  accept the same values as the reading that runs.
- The authority of the application decides which tools a caller sees, each call and each repeated call.
- A changing tool needs a key; the cooperating database change, durable key and result share its transaction.
- A supervisor outside the process ends a server that passes its time, its memory, its writing or its child processes.

It is not an MCP client, and has no resources, prompts, Streamable HTTP or OAuth transport profile. Those are outside this candidate. The MCP server of
[DevKit](https://github.com/KaririCode-PHP/devkit) is for engineering work and has nothing to do with this one.

## Requirements

- PHP ^8.4; `kariricode/contract` ^2.17, `kariricode/exception` ^3.0.1,
  `kariricode/serializer` ^5.0 and `psr/log` ^3.0, as declared in
  [composer.json](composer.json).
- The host supplies authenticated `Identity` resolution, authorization,
  a contract `RateLimiter` and a PSR-3 logger. No model-generated data
  establishes identity or authority.
- Optional integration adapters use `kariricode/openapi` (development
  constraint ^3.2), `kariricode/authorization` (^5.3) and
  `kariricode/idempotency` (development lock: `v1.2.0`).
  These are not mandatory core dependencies.
- The optional supervisor is Linux-specific and needs `posix` and
  `pcntl`. The first local schema example below does not need supervision.

## Installation

There is no admitted published package. To examine the development runtime
and its locked optional adapters from the source branch:

```bash
git clone --branch work/ai-integration https://github.com/KaririCode-PHP/mcp.git
cd mcp
composer install --no-interaction --no-plugins --no-scripts
```

For a reproducible review, check out the exact candidate commit in PR #12.
The default branch and a moving development dependency are not substitutes
for a reviewed candidate lock. The example below uses the development
checkout's optional OpenAPI adapter.

## Usage

Start with a local data-validation example. It creates a closed schema
from a host-defined PHP type, reads a valid value and checks rejected values.
It does not start a server, contact a service, invoke any tool or perform
an external effect. Save the following as `example.php` in the source
checkout and run `php -d zend.assertions=1 -d assert.exception=1 example.php`.

```php
<?php
require_once getcwd() . '/vendor/autoload.php';

use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;

final readonly class DisplayNumber
{
    public function __construct(#[Property(description: 'A positive display number.', minimum: 1)] public int $number) {}
}

$type = TypedObject::of(DisplayNumber::class);
$schema = CanonicalJson::of($type->schema);
assert($schema === '{"additionalProperties":false,"properties":{"number":{"description":"A positive display number.","maximum":9007199254740991,"minimum":1,"type":"integer"}},"required":["number"],"type":"object"}');

$value = $type->read(new JsonObject(['number' => 42]));
assert($value instanceof DisplayNumber && $value->number === 42);
assert(CanonicalJson::of($type->write($value)) === '{"number":42}');

$cases = [
    [['number' => '42'], 'arguments.number is not an integer'],
    [['number' => 0], 'arguments.number is less than 1'],
    [['number' => 1, 'extra' => 'not declared'], 'arguments has a name that is not declared; it takes: number'],
];
foreach ($cases as [$arguments, $expectedRule]) {
    try {
        $type->read(new JsonObject($arguments));
        throw new LogicException('An invalid value was accepted.');
    } catch (RefusedValueException $refused) {
        assert($refused->violation->message === $expectedRule);
    }
}
```

The schema's allowed names and value constraints are checked by the same
adapter that reads the application type. The host remains responsible for
authorization and application semantics. See [ADR-004](docs/adr/ADR-004-closed-tool-schemas.md)
and the [M1 runtime evidence](docs/quality/M1-RUNTIME.md).

What a tool does is a class too. It runs after the arguments fitted and the authority said yes, and it can be tested
without any client:

```php
// illustrative: Invoice and Invoices are of the application
final readonly class FindInvoice implements ToolHandler
{
    public function __construct(private Invoices $invoices) {}

    public function handle(object $input, Invocation $invocation): Invoice
    {
        return $this->invoices->of($invocation->caller)->number($input->number);
    }
}

new FindInvoice($invoices)->handle(new InvoiceNumber(42), new Invocation($caller, Budget::of(milliseconds: 1_000, resultBytes: 65_536)));
```

A handler that takes long asks `$invocation->isCancelled()` between two steps, and stops when the client gave the call
up. `$invocation->progress($done, $total)` tells a client that asked for it how far the call is. The protocol wants a
greater `$done` each time, so a report that is not past the last one is not sent.

The program of the server sets the standard streams apart before it loads anything else, so that not even a failure of
the autoloader can write among the messages. The host gives the identity: over stdio its credential comes from the
environment, and never from a message. The process lives as long as its client, so the server asks for the identity at
each message. One that the host kept would still have the rights that were taken away since.

The tenant is the claim `tenant_id` of the identity. The rate is counted for each person of each tenant, the log names
both, and a tool with an effect refuses an identity without a tenant. A claim with another name is given to `Access` and
to `OnceInTransaction`, as `tenantClaim`.

After each request the server asks whether the process can serve another one. When it cannot, the client reads
`Internal error.` and the server ends, because a transaction that stayed open and a database that is gone both end with
their connection. The client starts the next one.

```php
// illustrative: the parts of the host come from its container
require __DIR__ . '/../vendor/kariricode/mcp/src/Core/Wire.php';

$wire = Wire::claim();

require __DIR__ . '/../vendor/autoload.php';

$credential = (string) getenv('INVOICES_KEY');

$server = new McpServer(
    info: new ServerInfo(name: 'invoices', version: '1.0.0'),
    tools: new ToolRegistry(
        new ReadingTool(
            new ToolInfo('find_invoice', 'Finds one invoice by its number.'),
            TypedObject::of(InvoiceNumber::class),
            TypedObject::of(Invoice::class),
            new FindInvoice($invoices),
        ),
    ),
    access: new Access(static fn(): ?Identity => $clients->identityOf($credential), new AuthorizerAuthority($authorizer, [
        'find_invoice' => new Permission(action: 'invoice.read', resource: 'invoice'),
    ]), $rateLimiter),
    log: $logger,
    healthy: static fn(): bool => !$pdo->inTransaction() && $pdo->query('SELECT 1') !== false,
);

$server->serve($wire);
```

The [books lab](https://github.com/KaririCode-PHP/examples/tree/main/labs/books-http-mcp) is a whole program, with one
use case for HTTP and for MCP.

## Tools with an effect

A `ChangingTool` needs a key for each call. The client creates it once for each effect that it intends, and sends it
through the extension `org.kariricode/idempotency` ([ADR-003](docs/adr/ADR-003-idempotency-key.md)). `OnceInTransaction`
runs the handler in the transaction that keeps the key:

```php
// illustrative: with the types and the handler of the application
$store = new PdoStore($pdo);   // the connection that OpenInvoice writes with

new ChangingTool(
    new ToolInfo('open_invoice', 'Opens an invoice for a customer.'),
    TypedObject::of(NewInvoice::class),
    TypedObject::of(Invoice::class),
    new OnceInTransaction(new OpenInvoice($pdo), new Idempotency($store), $store->transactional(...)),
);
```

A use case that already keeps its key in its own transaction implements `EffectHandler` instead. The authority is asked
before the key is looked up, and again when its claim returned, because the claim waits while another transaction holds
the key. A caller that lost its right by then, or cancelled the call, starts nothing and reads no stored result.

The second question is asked inside the transaction. An authority may read the rights through the same connection, with
the default isolation of SQLite, PostgreSQL, MySQL and MariaDB. PostgreSQL under `REPEATABLE READ` or `SERIALIZABLE`
shows there the rights from before the wait, so read them through another connection then.

What is under the key decides the rest:

| Under the key | The client reads |
| --- | --- |
| Nothing | The result of the effect, which runs now |
| The same request, with its result | The same result |
| The same request, and its result expired | `already_ran` |
| The same request, claimed and without a result | `unknown`, until the application settles it |
| Another request | `conflict` |

Only a new admitted operation may enter its cooperating transaction. Replay, expired-result, unknown and conflicting states do not dispatch it again. The last three are results with `isError`, and the word is
in `_meta`, under the name of the extension.

A database can end the transaction under the handler, as MySQL does on a deadlock, and the handler can go on. What it
writes after that must not stay without its key. The `transactional()` of `PdoStore` sees to it since version 1.1.1, and
a transaction of another origin has to do the same.

A rollback can fail too. Its transaction then stays open until the connection ends, and a later call would read there
what was never committed. This is why the check of the host asks for an open transaction.

A client that does not know the extension can call the tools that read, and no other.

## Call a tool in the same process

An application that runs a model itself, or an agent, calls its registered tools without a server. It finds the tool by
the name that the model proposed and gives it the proposed arguments. The input type, the authority, the key, the time
and the output type are checked as in a server:

```php
<?php
require_once getcwd() . '/vendor/autoload.php';

use KaririCode\Contract\Resilience\{RateLimitDecision, RateLimiter};
use KaririCode\Contract\Security\Identity;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Mcp\Contract\{Authority, ToolHandler};
use KaririCode\Mcp\Core\{ChangingTool, ToolRegistry};
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Integration\Idempotency\OnceInTransaction;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\ValueObject\{Access, Budget, CallResult, Invocation, ToolInfo};
use KaririCode\Serializer\ValueObject\JsonObject;

final readonly class Payment
{
    public function __construct(public int $invoice, public int $cents) {}
}

final readonly class PayInvoice implements ToolHandler
{
    public function __construct(private PDO $pdo) {}

    public function handle(object $input, Invocation $invocation): Payment
    {
        $insert = $this->pdo->prepare('INSERT INTO payments (tenant, invoice, cents) VALUES (?, ?, ?)');
        $insert->execute([$invocation->caller->claim('tenant_id'), $input->invoice, $input->cents]);

        return $input;
    }
}

// Stand-ins for what the application has: who is signed in, what a person may do, and how often.
$ana = new class implements Identity {
    public string $subject = 'ana';
    public array $roles = [], $scopes = [], $claims = ['tenant_id' => 'acme'];
    public function hasRole(string $role): bool { return false; }
    public function hasScope(string $scope): bool { return false; }
    public function hasAnyRole(string ...$roles): bool { return false; }
    public function hasAllScopes(string ...$scopes): bool { return false; }
    public function claim(string $key, mixed $default = null): mixed { return $this->claims[$key] ?? $default; }
    public function isAnonymous(): bool { return false; }
};
$rights = new class implements Authority {
    public function allows(Identity $caller, string $tool, ?object $input = null): bool { return $tool === 'pay_invoice'; }
};
$limiter = new class implements RateLimiter {
    public function attempt(string $key, int $cost = 1): RateLimitDecision { throw new LogicException('Only a server asks.'); }
    public function peek(string $key): RateLimitDecision { return $this->attempt($key); }
    public function reset(string $key): void {}
};
$access = new Access(static fn(): ?Identity => $ana, $rights, $limiter);

// The tools, once.
$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE payments (tenant TEXT, invoice INTEGER, cents INTEGER)');
$pdo->exec(PdoStore::createTable('sqlite'));
$store = new PdoStore($pdo);
$tools = new ToolRegistry(new ChangingTool(
    new ToolInfo('pay_invoice', 'Records the payment of an invoice.'),
    input: TypedObject::of(Payment::class),
    output: TypedObject::of(Payment::class),
    handler: new OnceInTransaction(new PayInvoice($pdo), new Idempotency($store), $store->transactional(...)),
));

// Each call. The key is of the application: one for each effect that it intends.
$call = static function (string $name, array $arguments, string $key) use ($access, $tools): ?CallResult {
    $caller = $access->caller();
    $tool = $tools->find($name);

    return $caller === null || $tool === null || !$access->allows($caller, $name)
        ? null   // this caller has no such tool
        : $tool->serve(
            arguments: new JsonObject($arguments),
            invocation: new Invocation($caller, Budget::of(milliseconds: 5_000, resultBytes: 65_536)),
            authority: $access,   // it finds the caller again after the wait for the key
            key: $key,
        );
};

$paid = $call('pay_invoice', ['invoice' => 42, 'cents' => 2_500], 'payment-of-invoice-42');
assert($paid?->outcome === CallOutcome::Answered && $paid->result?->json === '{"cents":2500,"invoice":42}');

$again = $call('pay_invoice', ['invoice' => 42, 'cents' => 2_500], 'payment-of-invoice-42');
assert($again?->replayed && $again->result?->json === $paid->result->json);
assert($pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn() === 1);

assert($call('pay_invoice', ['invoice' => '42', 'cents' => 1], 'another-payment-of-42')?->outcome === CallOutcome::InvalidArguments);
assert($call('pay_invoice', ['invoice' => 42, 'cents' => 1], 'short')?->outcome === CallOutcome::InvalidArguments);
assert($call('drop_table', [], 'another-payment-of-42') === null);
```

`$outcome` says how the call ended, `$result` has the checked result when there is one, and `$members` is the whole
answer as MCP writes it, with the text of a refusal. A key without 16 to 255 characters of `A-Z a-z 0-9 . _ ~ -` is
`invalid_arguments` for a tool with an effect. A tool that reads needs none.

`Access` finds the caller with a function of the application. Where a `ContextStorage` of `kariricode/contract` holds the
identity of the request, that is `static fn(): ?Identity => $context->find(Identity::class)`. This identity keeps the
roles that it had when the request began, so the authority has to look up a right that can go meanwhile.

What a server does around a call is the work of the application here:

- **The rate.** Nothing counts the calls. Count them for the person and the tenant together.
- **The record.** Nothing is written to a log. Write one record before `serve()` and one after it, as in
  [The log](#the-log), without the arguments and the result.
- **The time.** The budget is asked before the handler starts, and nothing ends one that hangs. Give the driver of the
  database a time limit of its own.
- **A failure.** What the handler throws reaches the application as it is. `Failure::of($thrown)->message`, of
  `kariricode/exception`, is what a model may read of it.
- **Transactions.** `OnceInTransaction` begins its own, and refuses a call while the connection has another one open.
  After a failure ask the connection whether one stayed open, and close the connection then.

## The supervisor

PHP cannot stop, from inside its process, a tool that never ends. A server belongs under `mcp-supervise`, which a client
starts in the place of the server. The limits are of the deployment, so all four have to be given:

```bash
vendor/bin/mcp-supervise --call-seconds=30 --memory-mib=256 --written-mib=8 --processes=0 -- \
    setpriv --pdeathsig KILL php bin/server.php
```

A host that stops the supervisor with a signal stops the server too. When the supervisor is killed it can do nothing,
and there `setpriv` helps, of util-linux: Linux then ends the server with its supervisor.

| Limit | What is counted |
| --- | --- |
| `--call-seconds` | The time of one message, from its reading to its last byte. The start of the server has the same time, and so has its end after the client closed the input |
| `--memory-mib` | The resident memory of the server and of every process that it started, together |
| `--written-mib` | What they write to standard output and standard error while one message is served |
| `--processes` | The child processes that live at once |

The private, versioned control channel acknowledges startup and the beginning and end of each writing epoch. The
server cannot start the next call until both output streams have drained and the current epoch has been accounted
for. Startup, idle and final drain are bounded separately. A blocked client retains the active deadline; an
incompatible legacy supervisor or server is rejected. A tracked surviving child that shares a writable output
descriptor prevents acknowledgement. These controls do not change the public MCP wire format.

A server that passes one is ended with everything that it started, daemons included. The client sees the end of the
output and starts the server again. A cooperating database change that committed with its key can be replayed without performing it again. Uncertain outcomes remain unknown and require host reconciliation; this does not establish exactly-once delivery to external systems. A server that runs without a supervisor says so in its log, and is outside the supported use
([ADR-006](docs/adr/ADR-006-supervised-process.md)).

The status of the supervisor is the one of the server when the server finished by itself, after its input. Otherwise the
status is 1, and one line on standard error says why:

| `mcp-supervise:` | What happened |
| --- | --- |
| `the server passed its limit of time` | It passed the limit that the line names: `time`, `memory`, `writing` or `child processes` |
| `the server ended before it was ready, or while it served a message` | An error at its start, or a tool that ended the process. What PHP says of it is in the lines before |
| `a process that a tool left can still write to the client` | It was started in the background and has the streams of the server. Work that goes on after its call belongs in a queue |
| `the server does not follow the protocol of this supervisor` | The two are not of the same version of this package |
| `the client is gone` | It closed the output of the server |
| `told to stop` | The supervisor got SIGTERM, SIGINT or SIGHUP |

## The log

The server writes to the PSR-3 logger of the host. A call has two records, at the level `info`:

| Message | Written | Members |
| --- | --- | --- |
| `MCP tool call started` | Before the tool starts | `tool`, `caller`, `tenant`, `trace` |
| `MCP tool call` | When the call ended | The same four, and `outcome`, `cancelled`, `replayed`, `milliseconds` |

- A call without the second record was cut: the supervisor ended the server, or the tool ended its own process.
- `cancelled` says that the client had given the call up, so it read no answer. The outcome beside it can be
  `answered`, because a tool with an effect may have finished.
- `replayed` says that the result is of an earlier call with the same key, and that no effect ran now.
- `trace` is the `traceparent` that the client sent, or null when it sent none in the form of W3C Trace Context.
- A call over the rate starts nothing and has only the second record.
- So has a call to a tool that the caller does not have, with the outcome `not_allowed` or `unknown_tool` and without the
  last three members. A name that nobody registered is a text of the client, so `tool` is null then.

A request that failed has a record at the level `error`, `MCP request failed`, because its client only reads
`Internal error.` It has the class of the `exception`, the file and the line where it was thrown as `at`, and the `rule`
when the result of a tool did not fit its schema, such as `result.total is less than 1`.

No record has an argument, a result or a message of an exception. A call whose first record cannot be written does not
start.

## Limits

- One client and one call at a time, over stdio. Remote transport is another slice.
- `Limits` holds what the server keeps by itself: 30 s to start something in a call, 1 MiB and 10,000 names for a
  message, 1 MiB for a result or for the text of a refusal, and 10 s to write one answer. A client that reads so slowly
  that an answer needs longer is gone for the server, which ends.
- A tool cannot use dates, unions, maps, recursive types or a pattern that PCRE and ECMA-262 could read in two ways. It
  is refused when it is registered.
- A text whose pattern repeats a group, such as `^(?:a|b)+$`, has at most 10,000 characters, and the schema says so. A
  class that repeats, such as `^[ab]+$`, has no such limit.
- A number with a fraction is the nearest double, and an integer goes up to 2^53 − 1. An exact identifier is text.
- An effect outside the database of the application cannot be in its transaction. No tool of this slice has one.
- The supervisor looks at the memory and at the processes every 50 ms. It stops accidents. Against an attack, a
  container with limits of the kernel is the control.
- Without `setpriv`, a server whose supervisor is killed ends after the call that it serves, and a call that never ends
  stays, with its transaction open.
- What a tool prints goes to standard error as it is.
- A request that the protocol refuses, such as one without the key that its tool needs, leaves no record. Neither does
  one that the client cancels before the server starts it.
- Results are data. Whether a model takes a text in them for an instruction is for the client to control.

## Architecture

| Path | Role |
| --- | --- |
| `src/Contract` | The ports: `Authority`, `EffectHandler`, `ToolHandler`, `ToolType`, `Channel`; and `Tool`, which `ReadingTool` and `ChangingTool` implement |
| `src/Core` | `McpServer`, `ToolRegistry`, `ReadingTool`, `ChangingTool`, `Wire`, and the guard in front of the tools |
| `src/Core/Codec` | The protocol: frames, reader, writer, stdio server (`@internal`) |
| `src/Core/Supervision` | What runs behind `bin/mcp-supervise` (`@internal`) |
| `src/ValueObject`, `src/Enum`, `src/Exception` | Data, outcomes and failures |
| `src/Integration` | The adapters: `OpenApi\TypedObject`, `Authorization\AuthorizerAuthority`, `Idempotency\OnceInTransaction` |
| `proof` | The compatibility proof of the codec and the differential test of the schemas, outside the package |

```text
client ─► codec ─► is there such a tool for this caller? ─► key ─► rate ─► arguments ─► authority ─► time ─► handler ─► result
```

A step that refuses ends the call, and nothing after it runs.

## Ecosystem

The core requires `kariricode/contract`, `kariricode/exception`, `kariricode/serializer` and `psr/log`. The adapters use
[openapi](https://github.com/KaririCode-PHP/openapi), [authorization](https://github.com/KaririCode-PHP/authorization)
and [idempotency](https://github.com/KaririCode-PHP/idempotency), which an application installs when it uses them.

This is one of the optional AI components, with [AI Platform](https://github.com/KaririCode-PHP/ai-platform),
[AI Agent](https://github.com/KaririCode-PHP/ai-agent) and
[AI Knowledge](https://github.com/KaririCode-PHP/ai-knowledge). Nothing in the framework depends on them.

## Errors

Each failure is one final class with one code of the block 5600–5699 of `kariricode/exception`, prefix `MCP`. All of them
implement `McpException`.

| Code | Class | Family | When | What it holds |
| --- | --- | --- | --- | --- |
| MCP_5600 | `InvalidToolException` | Configuration | A name out of form or taken, no description, or a definition that is no JSON | `$tool` |
| MCP_5601 | `UnsupportedTypeException` | Configuration | A type that the schema and the reader cannot both express | `$type`, `$keywords` |
| MCP_5602 | `InvalidLimitException` | Configuration | A limit out of its range | `$limit`, `$least`, `$most` |
| MCP_5603 | `InvalidServerInfoException` | Configuration | A name or a version of the server that no client can read | `$member` |
| MCP_5620 | `RefusedValueException` | Validation | Arguments that do not fit their schema | `$violation` |
| MCP_5621 | `InvalidResultException` | Runtime | A result that may not leave | `$violation`, `$bytes` |
| MCP_5640 | `StreamsTakenException` | Runtime | No standard streams to set apart | |
| MCP_5660 | `KeyNotKeptException` | Configuration | A key that cannot commit with its effect | `$claim` |
| MCP_5661 | `OperationRefusedException` | Conflict | Only inside the transaction of an effect: it undoes the claim of a call that may no longer run, and the client reads the reason | `$refusal` |
| MCP_5680 | `SupervisionException` | Runtime | Only from `mcp-supervise`, on its standard error: a system without `/proc`, `posix` or `pcntl`, or a command that does not start | |

A message begins with the code and says which rule was broken. It is the same each time, so it is safe in a log. Where
that happened is in the properties:

```php
use KaririCode\Mcp\Exception\UnsupportedTypeException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;

final readonly class Order
{
    /** @param list<string> $lines */
    public function __construct(public array $lines) {}
}

try {
    TypedObject::of(Order::class);
} catch (UnsupportedTypeException $refused) {
    assert($refused->getMessage() === '[MCP_5601] A list says what its items are, with #[Property(items: …)].');
    assert($refused->type === 'Order::$lines');
}
assert(isset($refused));
```

A `$violation` is the `ValidationError` of `kariricode/contract`: `$field` is the path of the member, such as
`arguments.number`, `$code` is the keyword of JSON Schema that it breaks, such as `minimum`, and `$message` says both,
such as `arguments.number is less than 1`. It never has the value.

A client reads none of these messages. It reads the rule that its arguments broke, the `clientMessage()` of a failure of
a tool that is `ClientSafe`, or `Internal error.` The family of `kariricode/contract` decides which: a client can act on
NotFound, Validation, Conflict and the like. A failure of Configuration, ContainerFailure or Runtime itself, or of no
family, is a fault of the server, and its text stays there even when it is `ClientSafe`.

## Conformance

| Standard | Status |
| --- | --- |
| KaririCode Specification 4.10.3 review target | The current development workflow pins admitted DevKit 1.14.0 (bundled Specification 4.10.1). The declared Specification remains 4.9.0 pending full review; `spec:check` reports that version difference and fails on the two undeclared levels below |
| ARFA 1.3 | No level declared |
| ASVS 5.0 | No level declared |
| MCP 2026-07-28 | The [M0 proof](proof/m0/README.md) describes the codec compatibility checks; the [M1 record](docs/quality/M1-RUNTIME.md) records internal development evidence, not full protocol or production admission |

The levels are declared after the maintainer approves their evidence.
The [M0 codec record](docs/quality/M0-CODEC-PROOF.md), [M1 entry gate](docs/quality/M1-ENTRY-GATE.md),
[M1 runtime record](docs/quality/M1-RUNTIME.md) and [admission plan](docs/quality/ADMISSION.md)
identify development measurements and outstanding requirements. Historical
results are bound to their recorded revision; they do not automatically
admit the current dependency successor. Owner-controlled security evidence,
independent reviews and signed release requirements remain applicable.

## Compatibility

| | |
| --- | --- |
| PHP | 8.4 and 8.5 |
| MCP | Revision 2026-07-28 over stdio. No other revision and no other transport |

Releases follow Semantic Versioning. The docblock of each type says what a version promises for it
([ADR-007](docs/adr/ADR-007-public-types.md)):

| Tier | Types | Promise |
| --- | --- | --- |
| `@api` | `Authority` | Its signature and the names of its parameters stay within a major version |
| `@experimental` | The other types that an application uses | They may change in a minor release, and the changelog says how to upgrade |
| `@internal` | The codec, the types behind `mcp-supervise`, and the helpers of both | None, so another package does not use them |

Require `^0.1`: Composer then takes no other minor release by itself. The texts of messages and the performance are not
part of the promise.

## Development

```bash
composer install     # the packages of composer.lock
kcode init           # the tools of devkit.lock
composer check       # style, PHPStan max, Psalm 1, complexity, loops, the suites, mutation, documents
composer security    # known vulnerabilities and secrets
proof/m0/run.sh      # the codec against the official schema, framework and SDK
proof/m1/run.sh      # the schemas against an independent validator
```

`kcode` is the [admitted DevKit 1.14.0](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.14.0). The two proofs also need Node 22, and the first one
Python 3.10.

## Documentation

- [KC-AI-007](docs/spec/KC-AI-007.md): the requirements
- [Trust boundaries](docs/architecture/TRUST_BOUNDARIES.md)
- ADRs: [protocol](docs/adr/ADR-001-protocol-adapter.md), [codec](docs/adr/ADR-002-protocol-codec.md),
  [key](docs/adr/ADR-003-idempotency-key.md), [schemas](docs/adr/ADR-004-closed-tool-schemas.md),
  [identity of an operation](docs/adr/ADR-005-operation-identity.md),
  [supervised process](docs/adr/ADR-006-supervised-process.md),
  [public types](docs/adr/ADR-007-public-types.md),
  [after the wait for a key](docs/adr/ADR-008-after-the-wait.md)
- Records: [slice M0](docs/quality/M0-CODEC-PROOF.md), [entry gate of slice M1](docs/quality/M1-ENTRY-GATE.md),
  [slice M1](docs/quality/M1-RUNTIME.md)
- [Traceability](tests/traceability.csv) and [admission plan](docs/quality/ADMISSION.md)
- [Portfolio of the AI components](https://github.com/KaririCode-PHP/ai-platform/blob/main/docs/architecture/PORTFOLIO.md)

## Security

[SECURITY.md](SECURITY.md) has the threat model with its tests, and says how to report a weakness in private.

## Contributing

Follow [AGENTS.md](AGENTS.md), the KaririCode Specification and Conventional Commits. A pull request brings its evidence,
and no gate is relaxed to pass.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE).
