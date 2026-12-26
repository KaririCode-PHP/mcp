# KaririCode MCP

[![CI](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Status](https://img.shields.io/badge/status-slice%20M1%20in%20review-orange)](#limits)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20target-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20target-blue)](SECURITY.md)
[![Spec target](https://img.shields.io/badge/Spec%20target-4.10.0-blue)](https://github.com/KaririCode-PHP/specification/tree/2e04f0f1a913da6c5cb54253953eaa80fae3eb3e)


A Model Context Protocol server for the tools of a PHP application, over stdio: closed schemas from your own types, authorization on every call, and one effect for each key.

A model calls tools, and it repeats them: a server over stdio is restarted, and the calls in flight are sent again.
With this package a tool gets only arguments that fit its type, only for a caller that may make this very call, and a
tool with an effect runs once for its key, whatever happened to the first answer.

**Status: slice M1, in review.** There is no release, no ARFA or ASVS level is declared, and the API can still change.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Tools with an effect](#tools-with-an-effect)
- [The supervisor](#the-supervisor)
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

- It speaks the revision `2026-07-28` over stdio, with `server/discover`, `tools/list` and `tools/call`.
- The two types of a tool are PHP classes. The schemas that it publishes come from them, are closed at every depth, and
  accept the same values as the reading that runs.
- The authority of the application decides which tools a caller sees, each call and each repeated call.
- A tool says whether it has an effect. One that has needs a key, and the key, the effect and the result commit together.
- A supervisor outside the process ends a server that passes its time, its memory, its writing or its child processes.

It is not a client, and it has no resources, prompts or HTTP. The MCP server of
[DevKit](https://github.com/KaririCode-PHP/devkit) is for engineering work and has nothing to do with this one.

## Requirements

- PHP 8.4 or later. The supervisor needs Linux and the extensions `posix` and `pcntl`. The official PHP images for
  Docker come without `pcntl`.
- An `Identity` that the host finds and checks at each message, and a `RateLimiter`, both of
  [kariricode/contract](https://github.com/KaririCode-PHP/contract). A PSR-3 logger.
- For the adapters: `kariricode/openapi` (schemas), `kariricode/authorization` (decisions) and `kariricode/idempotency`
  1.1.1 or later (keys).

## Installation

There is no release. Until the first one, a project takes a commit of the repository:

```bash
composer config repositories.kariricode-mcp vcs https://github.com/KaririCode-PHP/mcp
composer require kariricode/mcp:dev-main kariricode/openapi
```

## Usage

A type is a class whose constructor takes every public property. `#[Property]` gives a property its description, its
bounds and its pattern. What does not fit is refused by its rule, and a name that the type does not have is not ignored:

```php
<?php

use KaririCode\Mcp\Exception\RefusedValueException;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\OpenApi\Attribute\Property;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;

final readonly class InvoiceNumber
{
    public function __construct(#[Property(description: 'As printed.', minimum: 1)] public int $number) {}
}

$type = TypedObject::of(InvoiceNumber::class);

echo CanonicalJson::of($type->schema), "\n";
// {"additionalProperties":false,"properties":{"number":{"description":"As printed.","maximum":9007199254740991,"minimum":1,"type":"integer"}},"required":["number"],"type":"object"}

echo $type->read(new JsonObject(['number' => 42]))->number, "\n";   // 42

foreach ([['number' => '42'], ['number' => 0], ['number' => 1, 'tenant' => 'exu']] as $arguments) {
    try {
        $type->read(new JsonObject($arguments));
    } catch (RefusedValueException $refused) {
        echo $refused->rule, "\n";
    }
}
// arguments.number is not an integer
// arguments.number is less than 1
// arguments has a name that is not declared; it takes: number
```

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

The program of the server sets the standard streams apart before it loads anything else, so that not even a failure of
the autoloader can write among the messages. The host gives the identity: over stdio its credential comes from the
environment, and never from a message. The process lives as long as its client, so the server asks for the identity at
each message. One that the host kept would still have the rights that were taken away since.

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
first in every case. Then what is under the key decides:

| Under the key | The client reads |
| --- | --- |
| Nothing | The result of the effect, which runs now |
| The same request, with its result | The same result |
| The same request, and its result expired | `already_ran` |
| The same request, claimed and without a result | `unknown`, until the application settles it |
| Another request | `conflict` |

Only the first one runs anything, however much time passed. The last three are results with `isError`, and the word is
in `_meta`, under the name of the extension.

A database can end the transaction under the handler, as MySQL does on a deadlock, and the handler can go on. What it
writes after that must not stay without its key. The `transactional()` of `PdoStore` sees to it since version 1.1.1, and
a transaction of another origin has to do the same.

A rollback can fail too. Its transaction then stays open until the connection ends, and a later call would read there
what was never committed. This is why the check of the host asks for an open transaction.

A client that does not know the extension can call the tools that read, and no other.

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
| `--call-seconds` | The time of one message, from its reading to its last byte. The start of the server has the same time |
| `--memory-mib` | The resident memory of the server and of every process that it started, together |
| `--written-mib` | What they write to standard output and standard error while one message is served |
| `--processes` | The child processes that live at once |

The private, versioned control channel acknowledges startup and the beginning and end of each writing epoch. The
server cannot start the next call until both output streams have drained and the current epoch has been accounted
for. Startup, idle and final drain are bounded separately. A blocked client retains the active deadline; an
incompatible legacy supervisor or server is rejected. A tracked surviving child that shares a writable output
descriptor prevents acknowledgement. These controls do not change the public MCP wire format.

A server that passes one is ended with everything that it started, daemons included. The client sees the end of the
output and starts the server again. An effect either committed with its key or did not happen, so the call can be
repeated. A server that runs without a supervisor says so in its log, and is outside the supported use
([ADR-006](docs/adr/ADR-006-supervised-process.md)).

## Limits

- One client and one call at a time, over stdio. Remote transport is another slice.
- `Limits` holds what the server keeps by itself: 30 s to start something in a call, 1 MiB and 10,000 names for a
  message, 1 MiB for a result, and 10 s for an answer that nobody reads.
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
- What a tool prints goes to standard error as it is. The log of the package has no arguments and no results.
- Results are data. Whether a model takes a text in them for an instruction is for the client to control.

## Architecture

| Path | Role |
| --- | --- |
| `src/Contract` | The ports: `Authority`, `EffectHandler`, `ToolHandler`, `ToolType`, `Channel`; and `Tool`, which only the package implements |
| `src/Core` | `McpServer`, `ToolRegistry`, `ReadingTool`, `ChangingTool`, `Wire`, and the guard in front of the tools |
| `src/Core/Codec` | The protocol: frames, reader, writer, stdio server (`@internal`) |
| `src/Core/Supervision` | `Supervisor`, behind `bin/mcp-supervise` |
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

Codes come from the block 5600–5699 of `kariricode/exception`, prefix `MCP`. Every exception implements `McpException`.

| Code | Class | Family | When |
| --- | --- | --- | --- |
| MCP_5600 | `InvalidToolException` | Configuration | A name out of form or taken, no description, or a definition that is no canonical JSON |
| MCP_5601 | `UnsupportedTypeException` | Configuration | A type that the schema and the reader cannot both express |
| MCP_5602 | `InvalidLimitException` | Configuration | A limit out of its range |
| MCP_5620 | `RefusedValueException` | Validation | A value that breaks its schema |
| MCP_5621 | `InvalidResultException` | Runtime | A result that may not leave |
| MCP_5640 | `StreamsTakenException` | Runtime | No standard streams to set apart |
| MCP_5660 | `KeyNotKeptException` | Configuration | A key that cannot commit with its effect |
| MCP_5680 | `SupervisionException` | Runtime | A system without `/proc`, `posix` or `pcntl`, or a command that does not start |

A client never reads their messages. It reads the rule that its arguments broke, the `clientMessage()` of a failure that
is `ClientSafe`, or `Internal error.`

## Conformance

| Standard | Status |
| --- | --- |
| KaririCode Specification 4.10.0 target | The development gates use the admitted DevKit 1.13.0. The declared Specification remains 4.9.0 pending full review; `spec:check` reports that version difference and fails on the two undeclared levels below |
| ARFA 1.3 | No level declared |
| ASVS 5.0 | No level declared |
| MCP 2026-07-28 | The [proof](proof/m0/README.md) runs the official schema, the official conformance framework and the official PHP SDK against the codec |

The levels are declared after the maintainer approves their evidence. The [record of slice M1](docs/quality/M1-RUNTIME.md)
has the evidence of each criterion, and what is left.

## Compatibility

PHP 8.4 and 8.5. The package follows Semantic Versioning from its first release on: the types marked `@api` keep their
signatures within a major version, and those marked `@internal` may change.

## Development

```bash
composer install     # the packages of composer.lock
kcode init           # the tools of devkit.lock
composer check       # style, PHPStan max, Psalm 1, complexity, loops, the suites, mutation, documents
composer security    # known vulnerabilities and secrets
proof/m0/run.sh      # the codec against the official schema, framework and SDK
proof/m1/run.sh      # the schemas against an independent validator
```

`kcode` is the [admitted DevKit 1.13.0](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.13.0). The two proofs also need Node 22, and the first one
Python 3.10.

## Documentation

- [KC-AI-007](docs/spec/KC-AI-007.md): the requirements
- [Trust boundaries](docs/architecture/TRUST_BOUNDARIES.md)
- ADRs: [protocol](docs/adr/ADR-001-protocol-adapter.md), [codec](docs/adr/ADR-002-protocol-codec.md),
  [key](docs/adr/ADR-003-idempotency-key.md), [schemas](docs/adr/ADR-004-closed-tool-schemas.md),
  [identity of an operation](docs/adr/ADR-005-operation-identity.md),
  [supervised process](docs/adr/ADR-006-supervised-process.md)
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
