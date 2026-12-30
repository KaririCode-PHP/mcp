# KaririCode MCP

[![CI](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Spec](https://img.shields.io/badge/Spec-4.12.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.12.0)

Offers use cases of your PHP application to AI models as MCP tools, and asks your rules before every call.

An assistant can talk about invoice 42, but it cannot look it up or pay it. The Model Context Protocol (MCP) closes that
gap: a program says which tools it has, and the assistant calls them. The difficult part stays with the program. A model
makes up the arguments, the person who asks may see less than the application does, and when a connection breaks nobody
knows whether the payment was recorded. With this library a tool is a PHP class with a typed input and a typed output. A
value that does not fit never reaches it, your own rules decide about every call, and a call that is sent again does not
run its effect again.

With it you build a server that lets an assistant search the orders of the person who uses it, a tool that records a
payment once however often it is called, or an agent in your own PHP process that uses the same tools without a server.
It works in any PHP application on Linux and needs no framework. Only a tool that changes something needs a SQL database.
The library is experimental until 1.0, so a minor release may change its API.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Who may call what](#who-may-call-what)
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

You write a class for what a tool takes, one for what it returns and one for what it does. The library makes the JSON
schemas of the tool from the first two, and speaks MCP over standard input and output. The client starts your server as a
program of its own, gives it a credential in the environment and calls its tools. For each message the server asks your
application again who is there and what that person may do.

| You want to … | Use | See |
| --- | --- | --- |
| let an assistant look something up | a `ReadingTool` | [Usage](#usage) |
| let it change something, once | a `ChangingTool`, whose calls have a key | [Tools with an effect](#tools-with-an-effect) |
| show each person only the tools that they may use | an `Authority`, or your policies of `kariricode/authorization` | [Who may call what](#who-may-call-what) |
| call the tools from your own agent | the same tools, without a server | [Call a tool in the same process](#call-a-tool-in-the-same-process) |
| end a server that hangs or grows | `mcp-supervise`, with your limits | [The supervisor](#the-supervisor) |
| see later who called what | two log records for each call | [The log](#the-log) |

**Which clients can connect.** The server speaks the revision `2026-07-28` of MCP and no other. A client that opens with
`initialize`, as those of revision 2025-11-25 and earlier do, cannot connect: it reads an error that names the revision.
Ask the maker of your client for this revision. With the official TypeScript SDK, your application asks for it itself
([Connect a client](#connect-a-client)).

What stays in your application: signing people in, deciding who may do what, limiting how often they may ask, and keeping
the log and the data. [authenticator](https://github.com/KaririCode-PHP/authenticator),
[authorization](https://github.com/KaririCode-PHP/authorization),
[rate-limiter](https://github.com/KaririCode-PHP/rate-limiter), [logging](https://github.com/KaririCode-PHP/logging) and
[idempotency](https://github.com/KaririCode-PHP/idempotency) help with these. The library is not an MCP client. It has no
resources, no prompts and no transport over HTTP.

## Features

- **Tools.** A tool has a name, a description, two types and a handler. One kind only reads. The other changes something,
  and each call to it has a key. A name that a model sends selects a registered tool or nothing, and never becomes a class
  or a path (`ReadingTool`, `ChangingTool`, `ToolHandler`, `ToolInfo`, `ToolRegistry`, `Tool`; [Usage](#usage)).
- **Types and schemas.** Your PHP classes are the schemas: integers, numbers, texts, booleans, enums, lists and nested
  classes, with the bounds and patterns that you write on them. A schema takes no name that the class does not have, and
  no value is converted. A value fits the schema exactly when the library reads it (`TypedObject`, `ToolType`;
  [ADR-004](docs/adr/ADR-004-closed-tool-schemas.md)).
- **Access.** Your rules decide which tools a person sees, and they decide about each call and each repeated call. The
  person comes from your authentication, and never from a message (`Authority`, `Access`, `AuthorizerAuthority`,
  `Permission`; [Who may call what](#who-may-call-what)).
- **Effects that run once.** The key, the change and the result are one transaction, on SQLite, PostgreSQL, MySQL or
  MariaDB. The same call again reads the stored result, and another call under that key is refused (`OnceInTransaction`,
  `EffectHandler`, `Operation`, `Recorded`; [Tools with an effect](#tools-with-an-effect)).
- **The server.** `server/discover`, `tools/list` and `tools/call`, with progress and cancellation, and with limits for
  time, bytes and names (`McpServer`, `Wire`, `ServerInfo`, `Limits`, `Invocation`, `Budget`, `Channel`;
  [The server](#the-server)).
- **The supervisor.** A command outside the server that ends it when a call takes too long, or when it needs too much
  memory, writes too much or starts processes (`bin/mcp-supervise`; [The supervisor](#the-supervisor)).
- **Calls without a server.** The same tools with the same checks, in the process of your agent (`CallResult`,
  `CheckedResult`, `CallOutcome`; [Call a tool in the same process](#call-a-tool-in-the-same-process)).
- **Failures.** One exception class with one code for each failure, and fixed texts that hold no data
  (`McpException`, `McpCode`; [Errors](#errors)).

All of it is experimental, except for `Authority`, which is stable ([Compatibility](#compatibility)).

## Requirements

| Requirement | Needed for |
| --- | --- |
| PHP ^8.4 (64-bit) on Linux | everything |
| `kariricode/contract` ^2.17 or ^3.0, `kariricode/exception` ^3.0, `kariricode/serializer` ^5.0, `psr/log` ^3.0 | everything (installed automatically) |
| `kariricode/openapi` ^3.2 | `TypedObject`, which makes the schemas from your classes |
| `kariricode/authorization` ^5.3 | `AuthorizerAuthority`. An `Authority` of your own needs nothing |
| `kariricode/idempotency` ^1.2 and a PDO driver for SQLite, PostgreSQL, MySQL or MariaDB | `OnceInTransaction`, for tools with an effect |
| `ext-posix` and `ext-pcntl` | `mcp-supervise`, which every server needs |
| an `Identity` and a `RateLimiter` of `kariricode/contract`, and a PSR-3 logger | a server |

## Installation

```bash
composer config repositories.kariricode-mcp vcs https://github.com/KaririCode-PHP/mcp
composer require kariricode/mcp kariricode/openapi kariricode/authorization kariricode/idempotency
```

The first line is needed for as long as the package is not listed on Packagist. The last three packages belong to the
adapters, so leave out the ones that you do not use.

## Usage

### A tool

This example runs as it is. It has a tool that finds an invoice, the rule for who may use it, and three calls:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Contract\Exception\{ClientSafe, NotFound};
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Contract\{Authority, ToolHandler};
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\ValueObject\{Budget, CallResult, Invocation, ToolInfo};
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\Serializer\ValueObject\JsonObject;

// What a model has to send, and what it gets back.
final readonly class InvoiceNumber
{
    public function __construct(#[Property(description: 'As printed on the invoice.', minimum: 1)] public int $number) {}
}

final readonly class Invoice
{
    public function __construct(public int $number, public string $customer, public int $cents, public bool $paid) {}
}

/** What the tool does. It looks among the invoices of the tenant of the caller. */
final readonly class FindInvoice implements ToolHandler
{
    public function __construct(private array $invoices) {}

    public function handle(object $input, Invocation $invocation): Invoice
    {
        return $this->invoices[$invocation->caller->claim('tenant_id')][$input->number] ?? throw new InvoiceNotFound();
    }
}

/** A failure that the model may read, because it can act on it. */
final class InvoiceNotFound extends RuntimeException implements NotFound, ClientSafe
{
    public function clientMessage(): string { return 'There is no invoice with this number.'; }
}

/** Your rules: who may use which tool, and for what. */
final readonly class Rules implements Authority
{
    public function allows(Identity $caller, string $tool, ?object $input = null): bool
    {
        return $tool === 'find_invoice' && $caller->hasRole('accountant');
    }
}

/** Stands for the identity that your authentication provides. */
final readonly class Person implements Identity
{
    public array $scopes;
    public array $claims;

    public function __construct(public string $subject, string $tenant, public array $roles)
    {
        $this->scopes = [];
        $this->claims = ['tenant_id' => $tenant];
    }

    public function hasRole(string $role): bool { return in_array($role, $this->roles, true); }
    public function hasScope(string $scope): bool { return false; }
    public function hasAnyRole(string ...$roles): bool { return array_intersect($roles, $this->roles) !== []; }
    public function hasAllScopes(string ...$scopes): bool { return $scopes === []; }
    public function claim(string $key, mixed $default = null): mixed { return $this->claims[$key] ?? $default; }
    public function isAnonymous(): bool { return false; }
}

$findInvoice = new ReadingTool(
    new ToolInfo('find_invoice', 'Finds one invoice by its number.'),
    input: TypedObject::of(InvoiceNumber::class),
    output: TypedObject::of(Invoice::class),
    handler: new FindInvoice(['acme' => [42 => new Invoice(42, 'Livraria Cariri', 12_000, paid: false)]]),
);

// A server makes this call for each message. Here it is made by hand, as in a test of the tool.
$call = static fn(Person $caller, array $arguments): CallResult => $findInvoice->serve(
    arguments: new JsonObject($arguments),
    invocation: new Invocation($caller, Budget::of(milliseconds: 1_000, resultBytes: 65_536)),
    authority: new Rules(),
    key: null,
);

$ana = new Person('ana', 'acme', ['accountant']);
$ben = new Person('ben', 'acme', []);

assert($call($ana, ['number' => 42])->result?->json === '{"cents":12000,"customer":"Livraria Cariri","number":42,"paid":false}');
assert($call($ana, ['number' => '42'])->outcome === CallOutcome::InvalidArguments);   // a text is not a number
assert($call($ben, ['number' => 42])->outcome === CallOutcome::NotAllowed);
```

A model that asks for invoice 43 reads `There is no invoice with this number.`, and one that sends `"42"` reads
`Invalid arguments: arguments.number is not an integer.` When anything else fails in the tool, the model reads
`Internal error.`, and your log says what failed and where ([Errors](#errors)).

A handler that takes long asks `$invocation->isCancelled()` between two steps, and stops when the client gave the call
up. `$invocation->progress($done, $total)` tells a client that asked for it how far the call is. `$done` has to grow each
time: a report that is not past the last one is not sent.

### The server

A server is a program of its own, which the client starts. It belongs under `mcp-supervise`, because PHP cannot stop,
from inside its process, a tool that never ends. A server without the supervisor is outside the supported use
([The supervisor](#the-supervisor)).

```php
// illustrative: bin/invoices-mcp.php, with the parts of your application: $people, $limiter, $logger and $pdo
require dirname(__DIR__) . '/vendor/kariricode/mcp/src/Core/Wire.php';

$wire = Wire::claim();     // first of all: from here on, only messages reach the client

require dirname(__DIR__) . '/vendor/autoload.php';

$server = new McpServer(
    info: new ServerInfo(name: 'invoices', version: '1.0.0'),
    tools: new ToolRegistry($findInvoice),
    access: new Access(static fn(): ?Identity => $people->withKey((string) getenv('INVOICES_KEY')), new Rules(), $limiter),
    log: $logger,
    healthy: static fn(): bool => !$pdo->inTransaction() && $pdo->query('SELECT 1') !== false,
);

$server->serve($wire);
```

- `Wire::claim()` sets the standard streams apart before anything else is loaded. What PHP or a tool prints after that
  goes to standard error, and not among the messages.
- The credential comes from the environment of the process. The function in `Access` finds the person behind it.
- After each request the server asks `healthy` whether the process can serve another one. On a no the client reads
  `Internal error.` and the server ends, because a transaction that stayed open and a database that is gone both end with
  their connection. The client starts the next server.

The server answers what it is sent, so a terminal is enough to try it:

```bash
META='"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}'
echo '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{'"$META"'}}' |
    INVOICES_KEY=the-key-of-ana vendor/bin/mcp-supervise \
        --call-seconds=30 --memory-mib=256 --written-mib=8 --processes=0 -- \
        setpriv --pdeathsig KILL php bin/invoices-mcp.php
```

### Connect a client

An application with the official TypeScript SDK (`@modelcontextprotocol/client` 2.6.0) asks for the revision, which is not
the default of the SDK:

```js
import { Client } from '@modelcontextprotocol/client';
import { StdioClientTransport } from '@modelcontextprotocol/client/stdio';

const client = new Client({ name: 'my-assistant', version: '1.0.0' }, {
  versionNegotiation: { mode: { pin: '2026-07-28' } },
});

await client.connect(new StdioClientTransport({
  command: 'vendor/bin/mcp-supervise',
  args: ['--call-seconds=30', '--memory-mib=256', '--written-mib=8', '--processes=0', '--',
    'setpriv', '--pdeathsig', 'KILL', 'php', 'bin/invoices-mcp.php'],
  env: { INVOICES_KEY: 'the-key-of-ana' },
}));

const answer = await client.callTool({ name: 'find_invoice', arguments: { number: 42 } });
console.log(answer.structuredContent);   // { cents: 12000, customer: 'Livraria Cariri', number: 42, paid: false }
await client.close();   // ends the server; without it this program does not end
```

The [books lab](https://github.com/KaririCode-PHP/examples/tree/main/labs/books-http-mcp) is a whole application, with one
use case for HTTP and for MCP. It was written for a state of this library before 0.1.0, so some of its names differ from
the ones on this page.

## Who may call what

**Who is it?** The function that you give to `Access` answers. The server asks it at each message, because its process
lives as long as the client: one that kept the person would still have the rights that were taken away since. The function
returns null for nobody, and then there are no tools.

**What may they do?** Your `Authority` answers. Without an input the question is whether the tool is in the list of this
person. With the input it is whether the call may run. Each call asks again, and so does each repeated call. A person who
may not use a tool does not see it, and a call to it reads like a call to a tool that does not exist.
`AuthorizerAuthority` hands the question to the policies of `kariricode/authorization`:

```php
// illustrative: $authorizer is the one of your application
$rules = new AuthorizerAuthority($authorizer, [
    'find_invoice' => new Permission(action: 'invoice.read', resource: 'invoice'),
    'pay_invoice' => new Permission(action: 'invoice.pay', resource: 'invoice'),
]);
```

A policy finds the input of the call in the attribute `input`. A tool without a permission is denied.

**How often?** Your `RateLimiter` answers, for each person of each tenant. It counts the calls to a tool that the person
has. The list is not counted, and neither is a call that is refused before: to another name, or without its key.

The tenant is the claim `tenant_id` of the identity, a text of 1 to 128 characters. The log names it beside the person,
and a tool with an effect refuses an identity without one. An identity whose claim is anything else, such as a number, is
nobody. When your claim has another name, give it as `tenantClaim` to `Access` and to `OnceInTransaction`: nothing compares
the two, and with one of them left out the rate, the log and the key are not of the same tenant.

## Tools with an effect

A `ChangingTool` needs a key for each call. The client creates one for each effect that it intends, keeps it until it has
the answer, and sends it with the call. The key travels in the extension `org.kariricode/idempotency`
([ADR-003](docs/adr/ADR-003-idempotency-key.md)), which the client declares. With the official SDK
([Connect a client](#connect-a-client)):

```js
const client = new Client({ name: 'my-assistant', version: '1.0.0' }, {
  capabilities: { extensions: { 'org.kariricode/idempotency': {} } },
  versionNegotiation: { mode: { pin: '2026-07-28' } },
});
// after client.connect(), as above
await client.callTool({
  name: 'pay_invoice',
  arguments: { invoice: 42, cents: 2500 },
  _meta: { 'org.kariricode/idempotencyKey': 'payment-of-invoice-42' },
});
```

`OnceInTransaction` runs the handler in the transaction that keeps the key:

```php
// illustrative: PayInvoice, Payment and $pdo are those of the example in the next section
$store = new PdoStore($pdo);   // the connection that PayInvoice writes with

$payInvoice = new ChangingTool(
    new ToolInfo('pay_invoice', 'Records the payment of an invoice.'),
    input: TypedObject::of(Payment::class),
    output: TypedObject::of(Payment::class),
    handler: new OnceInTransaction(new PayInvoice($pdo), new Idempotency($store), $store->transactional(...)),
);
```

A key is a text of 16 to 255 characters from `A-Z a-z 0-9 . _ ~ -`, such as a UUID.
[kariricode/ai-agent](https://github.com/KaririCode-PHP/ai-agent) has the same form for its keys. What is under the key
decides what happens:

| Under the key | The client reads |
| --- | --- |
| Nothing | The result of the effect, which runs now |
| The same request, with its result | The same result |
| The same request, and its result expired | `already_ran` |
| The same request, claimed and without a result | `unknown`, until your application finds out what happened and settles it |
| Another request | `conflict` |

Only the first line runs anything, however much time passed. The last three are results with `isError`, and the word is in
`_meta`, under the name of the extension.

A result is kept for a day, or for the `ttlSeconds` that you give `Idempotency`. After that no client reads it, but its
row still holds it until your application calls `PdoStore::eraseExpiredResults()`. Run that on a schedule. The key stays.

Two calls with one key can arrive at the same time, in two servers. The second one waits, and then your rules are asked
once more: a person who lost the right in the meantime, or a client that cancelled, starts nothing and reads no stored
result. That question is asked inside the transaction. An `Authority` may read the rights through the same connection, with
the default isolation of SQLite, PostgreSQL, MySQL and MariaDB. PostgreSQL under `REPEATABLE READ` or `SERIALIZABLE` shows
there the rights from before the wait, so read them through another connection then
([ADR-008](docs/adr/ADR-008-after-the-wait.md)).

- **Your own transaction.** The database can end a transaction under the handler, as MySQL does on a deadlock, and the
  handler can go on. What it writes after that must not stay without its key. `PdoStore::transactional()` sees to it, and a
  function of yours in its place has to do the same.
- **Your own key.** A use case that already keeps its key in its transaction implements `EffectHandler` instead.
- **Clients without the extension.** They can call the tools that read, and no others.

## Call a tool in the same process

An application that runs a model itself, or an agent, calls its registered tools without a server. It finds the tool by
the name that the model proposed and gives it the proposed arguments. The input type, the rules, the key, the time and the
output type are checked as in a server:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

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
$rules = new class implements Authority {
    public function allows(Identity $caller, string $tool, ?object $input = null): bool { return $tool === 'pay_invoice'; }
};
$limiter = new class implements RateLimiter {
    public function attempt(string $key, int $cost = 1): RateLimitDecision { throw new LogicException('Only a server asks.'); }
    public function peek(string $key): RateLimitDecision { return $this->attempt($key); }
    public function reset(string $key): void {}
};
$access = new Access(static fn(): ?Identity => $ana, $rules, $limiter);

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

$other = $call('pay_invoice', ['invoice' => 42, 'cents' => 9_900], 'payment-of-invoice-42');
assert($other?->outcome === CallOutcome::Conflict);   // the key belongs to another request

assert($call('pay_invoice', ['invoice' => 42, 'cents' => 1], 'short')?->outcome === CallOutcome::InvalidArguments);
assert($call('drop_table', [], 'another-payment-of-42') === null);
```

`$outcome` says how the call ended, `$result` has the checked result when there is one, and `$members` is the whole
answer as MCP writes it, with the text of a refusal. A tool that reads needs no key.

`Access` finds the caller with a function of the application. Where a `ContextStorage` of `kariricode/contract` holds the
identity of the request, that is `static fn(): ?Identity => $context->find(Identity::class)`. This identity keeps the
roles that it had when the request began, so an `Authority` has to look up a right that can go meanwhile.

What a server does around a call is the work of the application here:

- **The rate.** Nothing counts the calls. Count them for the person and the tenant together.
- **The record.** Nothing is written to a log. Write one record before `serve()` and one after it, as in
  [The log](#the-log), without the arguments and the result.
- **The time.** The budget is asked before the handler starts, and nothing ends one that hangs. Give the driver of the
  database a time limit of its own.
- **A failure.** What the handler throws reaches the application as it is, and so does what your rules throw.
  `Failure::of($thrown)->message`, of `kariricode/exception`, is what a model may read of a failure of the handler. One of
  the rules is not for the model.
- **Transactions.** `OnceInTransaction` begins its own, and refuses a call while the connection has another one open.
  After a failure ask the connection whether one stayed open, and close the connection then.

## The supervisor

A client starts `mcp-supervise` in the place of the server, and the command starts the server. It passes the messages on
as they are and watches four limits. They belong to your deployment, so none of them has a default:

```bash
vendor/bin/mcp-supervise --call-seconds=30 --memory-mib=256 --written-mib=8 --processes=0 -- \
    setpriv --pdeathsig KILL php bin/invoices-mcp.php
```

| Limit | What is counted |
| --- | --- |
| `--call-seconds` | The time of one message, from its reading to its last byte. The start of the server has the same time, and so has its end after the client closed the input |
| `--memory-mib` | The resident memory of the server and of every process that it started, together |
| `--written-mib` | What they write to standard output and standard error while one message is served |
| `--processes` | The child processes that live at once |

A server that passes one is ended with everything that it started, daemons included. Only a process that left its parent,
cleared its environment and closed all that it got is not found. The client sees the end of the output, starts the server
again and repeats the call. An effect that was committed with its key is not run again, and one that was not committed did
not happen. An effect outside your database is not covered by this.

The server and the supervisor speak over two pipes, and both have to be of the same version of this package
([ADR-006](docs/adr/ADR-006-supervised-process.md)). The server says when it begins a message and when it ended it, and
begins the next one after the supervisor counted and passed on all that was written. A program that a tool starts inherits
the two pipes, and ends the server when it writes to them. So a tool that starts another server of this package starts it
under a supervisor of its own.

A host that stops the supervisor with a signal stops the server too. When the supervisor is killed it can do nothing, and
there `setpriv` helps, of util-linux: Linux then ends the server with its supervisor. A program that a tool had started
goes on then.

The exit status is the one of the server when the server ended by itself between two messages, as it does after its input
ended, or after your check said that the process is not healthy. Otherwise it is 1, and one line on standard error says
why:

| `mcp-supervise:` | What happened |
| --- | --- |
| `the server passed its limit of time` | It passed the limit that the line names: `time`, `memory`, `writing` or `child processes` |
| `the server ended before it was ready, while it served a message, or by a signal` | An error at its start, a tool that ended the process, a crash of PHP, a logger that throws, or a client that did not read in time. What PHP or [the log](#the-log) says of it is in the lines before |
| `a process that a tool left can still write to the client` | It was started in the background and has the streams of the server. Work that goes on after its call belongs in a queue |
| `the server does not follow the protocol of this supervisor` | The two are not of the same version of this package, or a program that a tool started wrote to their pipes |
| `the client is gone` | It closed the output of the server, or its standard error |
| `told to stop` | The supervisor got SIGTERM, SIGINT or SIGHUP |

That line is the last one. Before it the supervisor passes on what the server had already written to standard error,
within the limit of writing and for a second at most.

## The log

The server writes to your PSR-3 logger. A call has two records, at the level `info`:

| Message | Written | Members |
| --- | --- | --- |
| `MCP tool call started` | Before the tool starts | `tool`, `caller`, `tenant`, `trace` |
| `MCP tool call` | When the call ended | The same four, and `outcome`, `cancelled`, `replayed`, `milliseconds` |

- A call without the second record was cut: the supervisor ended the server, or the tool ended its own process. Or your
  logger could not write that record. Then the effect stays, and the client reads `Internal error.`
- `cancelled` says that the client had given the call up, so it read no answer. The outcome beside it can be
  `answered`, because a tool with an effect may have finished.
- `replayed` says that the result is of an earlier call with the same key, and that no effect ran now.
- `trace` is the `traceparent` that the client sent, or null when it sent none in the form of W3C Trace Context.
- A call over the rate starts nothing and has only the second record.
- So has a call to a tool that the caller does not have, with the outcome `not_allowed` or `unknown_tool` and without the
  last three members. A name that nobody registered is a text of the client, so `tool` is null then. When your rules or
  the function that finds the person failed, the outcome is `failed`.

A request that failed has a record at the level `error`, `MCP request failed`, because its client only reads
`Internal error.` It has the class of the `exception`, the file and the line where it was thrown as `at`, the `trace`, and
the `rule` when the result of a tool did not fit its schema, such as `result.total is less than 1`.

No record has an argument, a result or a message of an exception. A call whose first record cannot be written does not
start.

A message that the protocol refuses, such as one that is no JSON or one without the key that its tool needs, has one
record at the level `notice`, `MCP message refused`. It has the `code` of the answer, the `reason` in the words of this
library, such as `Parse error.`, and the `trace` when the message got that far. It has no other text of the client, and
names neither the tool nor the person. A notification, a response, a blank line and a message that the client cancels
before it is served get no answer, and have no record.

When your logger throws for the record of a call or of a refused message, the client reads `Internal error.` instead of
the answer. When it throws for another record, such as `MCP request failed`, its exception can end the server.

The other records are about the server, and not about a call:

| Message | Level | When |
| --- | --- | --- |
| `MCP server without a supervisor` | `warning` | At the start, without `mcp-supervise` |
| `MCP lines waiting` | `warning` | The first time that more lines wait than the server reads ahead ([Limits](#limits)) |
| `MCP client gone` | `warning` | The client did not read in time or closed the output, and the server ends |
| `MCP server ended` | `error` | `healthy` said no or failed, and the server ends |
| `MCP answer not sent` | `error` | An answer could not be written as JSON, and the client reads `Internal error.` |

## Limits

What of MCP 2026-07-28 works, and what does not:

| Part of the protocol | Here |
| --- | --- |
| `server/discover`, `tools/list`, `tools/call`, progress, cancellation | Yes |
| Clients that open with `initialize`, of revision 2025-11-25 and earlier | Refused, with an error that names the revision |
| Streamable HTTP, and more than one client | No. One client over stdio, and one call at a time |
| Notifications about a changed list (`subscriptions/listen`) | No. A client asks for the list again |
| Pages in `tools/list` | No. The answer has the whole list |
| Results | Always an object, as data and as text. No images, sounds or links |
| Progress | In whole numbers |
| Resources, prompts, completion, and questions to the person or the model of the client | No |

Types and values:

- A tool cannot use dates, unions, maps, recursive types or a pattern that PCRE and ECMA-262 could read in two ways. It is
  refused when it is registered.
- A number with a fraction is the nearest double, and an integer goes up to 2^53 − 1. An exact identifier is text.
- A text whose pattern repeats a group, such as `^(?:a|b)+$`, has at most 10,000 characters, and the schema says so. A
  class that repeats, such as `^[ab]+$`, has no such limit.

The server:

- `Limits` holds what the server keeps by itself: 30 s to start something in a call, 1 MiB and 10,000 names for a
  message, 1 MiB for a result or for the text of a refusal, and 10 s to write one answer or one report of progress. A
  client that reads so slowly that this needs longer is gone for the server: the call reads as cancelled, the log says
  `MCP client gone`, and the server ends.
- Reading a message can take a hundred times its bytes in memory, and the server reads the next one beside it. Messages
  of 1 MiB can so pass the `memory_limit` of 128 MiB that PHP has by default, and the server ends then. Give it
  `memory_limit=256M` and `--memory-mib=320`, or a smaller `messageBytes`.
- When the client closes the input, the server still answers the messages that it was sent before, and then ends. A
  waiting call with an effect runs too.
- While a tool runs, the server reads up to 1,024 lines or 8 MiB ahead, whatever the lines are. A cancellation behind more
  than that is seen late, and the log says `MCP lines waiting`.
- What a tool prints goes to standard error as it is. The library takes nothing out of it.
- An effect outside the database of your application cannot be in its transaction, so nothing here makes it happen once.

The supervisor:

- It looks at the memory and at the processes every 50 ms while a message is served, and every second between two. It stops
  accidents. Against an attack, a container with limits of the kernel is the control.
- It reads the table of processes at each message, so a call costs more on a host with many of them. A container has a
  table of its own, and there it costs less than a millisecond
  ([measurement](docs/quality/M1-RUNTIME.md#what-a-supervised-call-costs)).
- Without `setpriv`, a server whose supervisor is killed ends after the call that it serves. A call that never ends stays,
  with its transaction open.

Results are data. Whether a model takes a text in them for an instruction is for the client to control.

## Architecture

| Folder | What is there |
| --- | --- |
| `src/Contract` | The ports: `Authority`, `EffectHandler`, `ToolHandler`, `ToolType` and `Channel`; and `Tool`, which `ReadingTool` and `ChangingTool` implement |
| `src/Core` | The server, the registry, the two kinds of tools, and the steps in front of a tool |
| `src/Core/Codec` | The protocol: lines, messages, answers. Internal |
| `src/Core/Supervision` | What runs behind `bin/mcp-supervise`. Internal |
| `src/ValueObject`, `src/Enum`, `src/Exception` | Data, outcomes and failures |
| `src/Integration` | The adapters for `kariricode/openapi`, `kariricode/authorization` and `kariricode/idempotency`. Each is loaded only when you use it |

```text
client ─► codec ─► is there such a tool for this caller? ─► key ─► rate ─► arguments ─► rules ─► time ─► handler ─► result
```

A step that refuses ends the call, and nothing after it runs.

## Ecosystem

- [kariricode/openapi](https://github.com/KaririCode-PHP/openapi) reads the schemas from your classes.
- [kariricode/authorization](https://github.com/KaririCode-PHP/authorization) holds policies, and
  [kariricode/idempotency](https://github.com/KaririCode-PHP/idempotency) keeps a key with its effect.
- [kariricode/ai-agent](https://github.com/KaririCode-PHP/ai-agent) runs an action that a model proposed, once, after your
  policy allowed it.
- [kariricode/ai-platform](https://github.com/KaririCode-PHP/ai-platform) asks a language model inside a budget and checks
  its answer.
- [kariricode/ai-knowledge](https://github.com/KaririCode-PHP/ai-knowledge) finds the passages of your documents that a
  person may read.
- The MCP server of [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) is for work on the code of a project,
  and has nothing to do with this one.

No library for AI needs another one of the four, and none needs the framework.

## Errors

A refusal is a value: `CallOutcome` has a case for each way in which a call can end. An exception means that the setup is
wrong or that something failed. Each failure is one final class with one code, and all of them implement `McpException`:

| Code | Class | Family | When | What it holds |
| --- | --- | --- | --- | --- |
| `MCP_5600` | `InvalidToolException` | Configuration | A name out of form or taken, no description, or a definition that is no JSON | `$tool` |
| `MCP_5601` | `UnsupportedTypeException` | Configuration | A type that the schema and the reader cannot both express | `$type`, `$keywords` |
| `MCP_5602` | `InvalidLimitException` | Configuration | A limit out of its range | `$limit`, `$least`, `$most` |
| `MCP_5603` | `InvalidServerInfoException` | Configuration | A name or a version of the server that no client can read | `$member` |
| `MCP_5620` | `RefusedValueException` | Validation | Arguments that do not fit their schema | `$violation` |
| `MCP_5621` | `InvalidResultException` | Configuration | A result that may not leave, which is a defect of the tool | `$violation`, `$bytes` |
| `MCP_5640` | `StreamsTakenException` | Runtime | No standard streams to set apart | |
| `MCP_5660` | `KeyNotKeptException` | Configuration | A key that cannot commit with its effect | `$claim` |
| `MCP_5661` | `OperationRefusedException` | Conflict | Only inside the transaction of an effect: it undoes the claim of a call that may no longer run, and the client reads the reason | `$refusal` |
| `MCP_5680` | `SupervisionException` | Configuration | In `mcp-supervise`, on its standard error: a system without `/proc`, `posix` or `pcntl`, or a command that does not start. From `McpServer::serve()`: the supervisor is gone, or is of another version of this package | |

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

| Standard | |
| --- | --- |
| [KaririCode Specification](https://github.com/KaririCode-PHP/specification) | 4.12.0. The [quality record](docs/quality/QD-V4120-COMPLIANCE.md) has the measured value of each gate |
| ARFA 1.3 | Level 1. [KC-AI-007](docs/spec/KC-AI-007.md#arfa-13) says where each principle is |
| OWASP ASVS 5.0 | Level 2. [SECURITY.md](SECURITY.md#asvs-50) maps the controls to its requirements and to their tests |
| MCP 2026-07-28 | The part that [KC-AI-007](docs/spec/KC-AI-007.md) names. [One proof](proof/m0/README.md) runs the codec against the official schema, the official conformance framework and the PHP SDK. [Another](proof/m1/README.md) compares the schemas of the tools with an independent validator |

## Compatibility

Releases follow [Semantic Versioning](https://semver.org/). Before 1.0 a minor release may change the API, and its
changelog says how to upgrade. Require `^0.1`, so that Composer takes no other minor release by itself.

| Tier | What | Promise |
| --- | --- | --- |
| `@api` | `Authority` | Its signature and the names of its parameters stay within a major version |
| `@experimental` | The other types that this page names, `mcp-supervise` with its options, statuses and lines, and the extension for the key | They may change in a minor release |
| `@internal` | The codec, the types behind `mcp-supervise`, `OperationRefusedException` and `SupervisionException` | None. Do not use them |

The library is tested with PHP 8.4 and 8.5. Texts of messages and performance are not part of any promise
([ADR-007](docs/adr/ADR-007-public-types.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), in the release that the
[workflow](.github/workflows/ci.yml) names. [CONTRIBUTING.md](CONTRIBUTING.md) says how to start the databases for the
tests.

```bash
composer install
kcode init
composer check             # style, analysis, complexity, all suites, mutation, documents
composer security          # advisories, secrets and the tests of the refusals
composer coverage          # the floors of the coverage; it needs PCOV or Xdebug
composer perf-cachegrind   # the instructions of a message and of a call; it needs Docker
```

## Documentation

- [KC-AI-007](docs/spec/KC-AI-007.md): the requirements, and [the tests of each one](tests/traceability.csv)
- [Trust boundaries](docs/architecture/TRUST_BOUNDARIES.md): who is trusted with what, and the steps of a call
- Decisions: [the revision](docs/adr/ADR-001-protocol-adapter.md), [a codec of our own](docs/adr/ADR-002-protocol-codec.md),
  [the key](docs/adr/ADR-003-idempotency-key.md), [closed schemas](docs/adr/ADR-004-closed-tool-schemas.md),
  [the identity of an operation](docs/adr/ADR-005-operation-identity.md),
  [the supervised process](docs/adr/ADR-006-supervised-process.md), [the public types](docs/adr/ADR-007-public-types.md),
  [after the wait for a key](docs/adr/ADR-008-after-the-wait.md)
- Measurements: [the gates of this release](docs/quality/QD-V4120-COMPLIANCE.md),
  [the codec against the protocol](docs/quality/M0-CODEC-PROOF.md),
  [the supervisor and what it costs](docs/quality/M1-RUNTIME.md)

## Security

[SECURITY.md](SECURITY.md) has the threat model and says how to report a vulnerability in private. Do not open a public
issue for one.

## Contributing

[CONTRIBUTING.md](CONTRIBUTING.md) has the setup and the rules. Questions and ideas are welcome as
[issues](https://github.com/KaririCode-PHP/mcp/issues). A pull request has to pass `composer check`.

## Changelog

[CHANGELOG.md](CHANGELOG.md)

## License

[MIT](LICENSE) © Walmir Silva / KaririCode Framework
