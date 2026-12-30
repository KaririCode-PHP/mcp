# Changelog

Notable changes of the library, for the people who use it. Versions follow [Semantic Versioning](https://semver.org/).
Before 1.0 a minor release may change the API.

## [Unreleased]

### Documentation

- The README asks for a 64-bit PHP. The library counts the time of a call in nanoseconds and keeps it in an integer, and on
  a PHP with 32-bit integers that ends in a `TypeError`.

## [0.1.0] - 2026-12-30

The first release. It offers the use cases of a PHP application to AI models as tools of the Model Context Protocol, in
the revision `2026-07-28` over standard input and output.

### Added

- Tools made of PHP classes: one kind that reads (`ReadingTool`) and one that changes something (`ChangingTool`).
  `TypedObject` makes the two schemas of a tool from its input and its output class, and reads values without converting
  them.
- A server (`McpServer`) that answers `server/discover`, `tools/list` and `tools/call`, with progress and cancellation,
  and with limits for time, bytes and names (`Limits`).
- Rules of the application for each call (`Authority`), and an adapter for the policies of `kariricode/authorization`
  (`AuthorizerAuthority`). A person sees only the tools that are for them. The person is found and the rules are asked
  for every message, and for an effect once more after its key was claimed.
- Effects that run once for each key (`OnceInTransaction`). The key, the change and the result are one transaction on
  SQLite, PostgreSQL, MySQL or MariaDB, through `kariricode/idempotency`. A client sends the key in the extension
  `org.kariricode/idempotency`.
- The same tools without a server, in the process of an application or an agent (`Tool::serve()`, `CallResult`).
- A supervisor (`mcp-supervise`) that ends a server which passes its limit of time, memory, writing or child processes,
  with what it started, daemons included. [The README](README.md#the-supervisor) says which process it does not find. It
  needs Linux and the extensions `posix` and `pcntl`.
- Two log records for each call, without its arguments and its result: one before the tool starts and one with the
  outcome. A message that the protocol refuses has one with the reason, and without its text.
- One exception class with one code for each failure, from `MCP_5600` on. All of them implement `McpException`.

### Before you start

- A client that opens with `initialize`, as those of revision 2025-11-25 and earlier do, cannot connect.
- `Authority` is stable. The other types are experimental, and a minor release may change them.
- The library needs PHP 8.4 or later on Linux, and `kariricode/exception` 3.
