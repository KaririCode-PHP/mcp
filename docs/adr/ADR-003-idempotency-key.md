# ADR-003: Carry the idempotency key of a tool call as an MCP extension

- Status: Accepted
- Date: 2026-12-22

## Context

KC-AI-007-R08 asks for an idempotency key and a canonical request digest, both
persisted before an external effect. A repeated call is an expected event: when a
stdio server exits unexpectedly, the protocol tells the client to restart it and
lets it send the requests in flight again.

The revision `2026-07-28` has no field for that key:

- The JSON-RPC `id` only has to differ from those of the requests still waiting
  for a response. A repeated call can carry another one.
- `idempotentHint` describes a tool, not a call, and a client treats tool
  annotations as untrusted by default.

What the protocol offers is an extension: a capability that both sides declare,
with `_meta` keys under a prefix that the vendor owns.

## Decision

The key is the MCP extension `org.kariricode/idempotency`. The server advertises it
in `server/discover`. The client declares it in its capabilities and sends the key
in `params._meta`, as `org.kariricode/idempotencyKey`:

```json
{
  "jsonrpc": "2.0",
  "id": 7,
  "method": "tools/call",
  "params": {
    "name": "create_invoice",
    "arguments": { "customer": "c-102", "amount_cents": 25000 },
    "_meta": {
      "io.modelcontextprotocol/protocolVersion": "2026-07-28",
      "io.modelcontextprotocol/clientCapabilities": {
        "extensions": { "org.kariricode/idempotency": {} }
      },
      "org.kariricode/idempotencyKey": "7c1f1b1e-6a0e-4f0b-9b57-2a5f0d1c9e44"
    }
  }
}
```

Every tool with an effect requires the key. The application says so when it
registers the tool, and a tool that does not say is treated as one with an effect.
A tool without an effect ignores the extension.

| Call to a tool with an effect | Answer |
| --- | --- |
| The client does not declare the extension | `MissingRequiredClientCapabilityError` (`-32021`), which names the extension |
| The key is missing or invalid | Invalid params (`-32602`) |
| The tenant already used the key with another request digest | A conflict |
| The tenant already used the key with the same digest | Authorization is checked again, then the stored result or the `unknown` state is returned |

None of the four enters the handler. The key is looked up inside the tenant of the
authenticated context, never across tenants.

The client application creates the key, once per intended effect and before the first
attempt. A model neither sees nor writes it.

## Consequences

- A generic MCP client does not know the extension, so it can call only the tools
  without an effect.
- No KaririCode specification covers an MCP client today. Until one implements the
  extension, a consumer that needs a tool with an effect writes that client.
- The record of a call has to outlive the process, so a tool with an effect needs a
  durable store.
- The official schema accepts the messages above, but the conformance framework does
  not know the extension. Its tests are ours, and slice M1 brings them.
- The format of the key is settled with the code of slice M1. Its retention is in
  [ADR-005](ADR-005-operation-identity.md).

## Settled in Slice M1

- **The form of the key** is the one of `kariricode/idempotency`: 16 to 255 letters, digits, `-`, `.`, `_` or `~`. A UUID
  has it. Any other value is `-32602`.
- **The key belongs to one caller of one tenant.** Both come from the identity of the host. The digest covers the name of
  the tool and the arguments in canonical JSON, so a key that is used with another tool is a conflict too.
- **The answers `conflict`, `unknown` and `already_ran`** are results with `isError`. Their `_meta` has
  `"org.kariricode/idempotency": {"state": "unknown"}`, so a client does not have to read the text.
- **A tool cannot be registered without saying whether it has an effect.** There are two classes, `ReadingTool` and
  `ChangingTool`, and no third one.
- **An application creates the key and sends it.** The client of the official TypeScript SDK 2.6.0 takes it in the `_meta`
  of a call. In the PHP SDK 0.10.0 `callTool()` takes no metadata, so a transport of the application adds it.

## Alternatives Considered

- **An argument of the tool.** Any client could send it. Rejected: the model writes the
  arguments, and a second proposal with another key would run the effect twice.
- **The JSON-RPC `id`.** Rejected: it does not identify an intended effect.
- **A key that the server creates when the client sends none.** It would let a generic
  client call every tool. Rejected: after a restart the server cannot tell a repeated
  call from a new one.
- **No key for a tool marked with `idempotentHint`.** Rejected: KC-AI-007-R08 makes no
  exception, and a hint is not evidence.

## References

- [KC-AI-007](../spec/KC-AI-007.md), requirements R04, R07 and R08.
- [Conformance blueprint](https://github.com/KaririCode-PHP/ai-platform/blob/5703b1782d12db830e6006c244a1b0e44474029f/docs/how-to/conformance-blueprint.md),
  decision D-04 and test REUSE-NEG-05.
- MCP 2026-07-28:
  [request ids and `_meta`](https://modelcontextprotocol.io/specification/2026-07-28/basic),
  [extension negotiation](https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning#extension-negotiation),
  [unexpected termination](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/stdio#unexpected-termination)
  and [tool annotations](https://modelcontextprotocol.io/specification/2026-07-28/server/tools).
