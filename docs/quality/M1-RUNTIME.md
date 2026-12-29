# The supervisor, measured

What `mcp-supervise` costs, and how it knows which message a byte belongs to.
[The supervisor](../../README.md#the-supervisor) says how to use it, and [ADR-006](../adr/ADR-006-supervised-process.md)
why there is one.

## What a supervised call costs

The median of 1,000 calls to a tool that does nothing, one after the other, in milliseconds. Each cell has the range of
three runs:

| Processes of the host | Without a supervisor | With one |
| --- | --- | --- |
| 1, in a container | 0.29 to 0.33 | 0.77 to 0.82 |
| 101, in a container | 0.25 to 0.43 | 2.2 to 3.2 |
| 310 | 0.25 to 0.30 | 6.0 to 7.9 |
| 560 | 0.24 to 0.34 | 11.0 to 13.5 |
| 810 | 0.24 to 0.30 | 15.1 to 16.5 |
| 1,060 | 0.26 to 0.31 | 21.1 to 21.9 |

The supervisor reads one line in `/proc` for each process of the host, when a message begins and when it ended. That is
about a hundredth of a millisecond for each line. It has to read them all, because a process that a tool started can be
anywhere in that table. A container has a table of its own, so there a supervised call takes less than a millisecond.
While a message is served the supervisor looks every 50 ms, and between two messages every second.

Measured on 2026-12-29 with PHP 8.4.21, and with 8.4.27 in the container, without OPcache, on an Intel Core i7-13620H
with Linux 6.18. Another machine gives other numbers. This command prints them, for the processes that are there and for
250, 500 and 750 more:

```bash
php tools/quality/supervision-cost.php 250 500 750
```

## Second review of supervision

[ADR-006](../adr/ADR-006-supervised-process.md) refers to this section by its name. It has the observation that the
acknowledged messages come from.

At first the server only said when a message began and when it ended, and went on. The supervisor could not tell then
which message a byte belonged to. Under a limit of 128 bytes, two messages of 96 bytes each are allowed, and one of 160
followed by one of 32 is not. From outside both are 192 bytes and the same four signals. A server that wrote 4,096 bytes
for one message and ended at once was reported as finished in eight of eight runs.

Now each side waits for the other. The server begins a message after the supervisor said yes to it, and the next one
after the supervisor counted and delivered all that was written for the last. An end gets its yes when both output pipes
are empty, every byte was delivered, and no process that a tool left can still write to them. The two speak in records
of twelve characters over a pipe of their own: `1H0000000000` says the version before the first message, `1B0000000001`
and `1E0000000001` are the begin and the end of that one, and the answer is the same record in small letters. A record
that is out of order, of another version or cut ends the server.

`EpochTest` has these cases with real processes: 96 and 96 bytes, 160 and 32, a client that does not read, a process
that is left behind, and records that do not follow the order.

## Between two messages

A connection can be quiet for as long as the client wants. What a server writes meanwhile, such as a line of its log,
has the time of one call to reach the client. A client that does not take it in this time ends the server. The bytes are
counted apart from those of a message.
